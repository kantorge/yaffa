<template>
  <!-- Hidden, not unmounted: the table keeps the result of a row action even if the reload after it fails -->
  <ai-document-table
    v-show="!isLoading && documents.length > 0"
    ref="table"
    :data-loaded="!isLoading"
    :documents="documents"
    :status-labels="statusLabels"
    :source-labels="sourceLabels"
    :finalize-in-place="true"
    @finalize="finalize"
    @document-changed="load"
  >
    <template #header>
      <div class="card-title">
        {{ __('Open AI documents for this account') }}
      </div>
    </template>
  </ai-document-table>
</template>

<script>
  import AiDocumentTable from '@/ai-documents/components/AiDocumentTable.vue';
  import { fetchAllDocuments } from '@/ai-documents/lib/fetchAllDocuments';
  import { openFinalizeForm } from '@/ai-documents/lib/openFinalizeForm';
  import * as toastHelpers from '@/shared/lib/toast';

  // Where a draft's identified account is, depending on its transaction type
  const ACCOUNT_KEYS = ['account', 'account_from', 'account_to'];

  /**
   * Open AI documents whose identified account is the given account. Hidden while loading and when there are none.
   * Drafts are finalized in the transaction form modals of the page.
   */
  export default {
    components: { AiDocumentTable },
    props: {
      accountId: { type: Number, required: true },
      // Free text filter of the account page, shared with the other tables
      search: { type: String, default: '' },
    },
    data() {
      return {
        documents: [],
        statusLabels: window.aiDocumentStatusLabels || {},
        sourceLabels: window.aiDocumentSourceLabels || {},
        isLoading: false,
        // Number of the newest load request; results of earlier ones are ignored
        loadRequest: 0,
        isOpeningFinalizeForm: false,
      };
    },
    watch: {
      search() {
        this.applySearch();
      },
    },
    mounted() {
      // Any new transaction may have finalized or closed (as a duplicate) one of the documents
      window.addEventListener('transaction-created', this.load);
      this.load();
    },
    beforeUnmount() {
      window.removeEventListener('transaction-created', this.load);
    },
    methods: {
      async load() {
        const request = ++this.loadRequest;
        this.isLoading = true;

        try {
          const documents = await fetchAllDocuments({ status: 'unprocessed' });

          if (request !== this.loadRequest) {
            return;
          }

          this.documents = documents.filter((document) =>
            ACCOUNT_KEYS.some(
              (key) =>
                document.processed_transaction_data?.matched_entities?.[key]
                  ?.id === this.accountId,
            ),
          );
        } catch (error) {
          if (request === this.loadRequest) {
            this.showLoadError(error);
          }
        } finally {
          if (request === this.loadRequest) {
            this.isLoading = false;
            // Once the table is visible, as this also recalculates its layout
            await this.$nextTick();
            this.applySearch();
          }
        }
      },
      applySearch() {
        this.$refs.table.applyFilters({ search: this.search });
      },
      showLoadError(error) {
        toastHelpers.showErrorToast(
          this.__('Error while loading AI documents: :errorMessage', {
            errorMessage: error.response?.data?.message || error.message,
          }),
        );
      },
      // The list only has the draft's matched entities; the form needs the fully enriched draft
      async finalize(documentId) {
        if (this.isOpeningFinalizeForm) {
          return;
        }

        this.isOpeningFinalizeForm = true;

        try {
          const response = await window.axios.get(
            window.route('api.v1.documents.show', { aiDocument: documentId }),
          );
          const document = response.data.document;

          // The list may be outdated
          if (
            document.status !== 'ready_for_review' ||
            !document.processed_transaction_data
          ) {
            toastHelpers.showErrorToast(
              this.__('Document cannot be finalized from current status'),
            );
            this.load();
            return;
          }

          openFinalizeForm(document.processed_transaction_data, document.id);
        } catch (error) {
          this.showLoadError(error);
        } finally {
          this.isOpeningFinalizeForm = false;
        }
      },
    },
  };
</script>
