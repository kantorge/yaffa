<template>
  <div class="row">
    <div class="col-12 col-lg-3">
      <onboarding-card
        class="mb-3"
        :card-title="__('Guided tour')"
        :completed-message="
          __('You can dismiss this widget to hide it forever.')
        "
        topic="AiDocuments"
      ></onboarding-card>

      <ai-document-actions
        :can-confirm-all="
          currentFilters.review === 'auto-recorded' &&
          reviewCounts.autoRecorded > 0
        "
        @open-upload-form="openUploadForm"
        @confirm-all="tableRef?.confirmAllShown()"
        @reprocess-open="reprocessOpen"
      ></ai-document-actions>

      <ai-document-filters
        :initial-status="initialStatus"
        :initial-source="initialSource"
        :initial-search="initialSearch"
        :initial-review="initialReview"
        :review-counts="reviewCounts"
        :status-options="statusLabels"
        :source-options="sourceLabels"
        @update="onFiltersUpdated"
      ></ai-document-filters>

      <date-range-filter-card
        :expanded="true"
        :show-update-button="false"
        :title="__('Received date')"
        component-id="aiDocumentDate"
        :initial-date-from="initialDateFrom"
        :initial-date-to="initialDateTo"
        :initial-preset="initialPreset"
        :update-url="false"
        @update="onDateRangeUpdated"
      ></date-range-filter-card>

      <date-range-filter-card
        :expanded="false"
        :show-update-button="false"
        :title="__('Detected transaction date')"
        component-id="aiDocumentDetectedDate"
        :initial-date-from="initialDetectedDateFrom"
        :initial-date-to="initialDetectedDateTo"
        :initial-preset="initialDetectedDatePreset"
        :update-url="false"
        @update="onDetectedDateRangeUpdated"
      ></date-range-filter-card>
    </div>
    <div class="col-12 col-lg-9">
      <div
        v-if="!aiProcessingEnabled"
        class="alert alert-warning d-flex justify-content-between align-items-center"
        role="alert"
      >
        <div>
          <i class="fa fa-exclamation-triangle me-1"></i>
          {{
            __(
              'AI processing is currently disabled. Uploaded or imported documents will not be processed until it is enabled.',
            )
          }}
        </div>
        <a class="btn btn-sm btn-outline-warning" :href="aiSettingsUrl">
          {{ __('Open AI settings') }}
        </a>
      </div>

      <ai-document-table
        ref="tableRef"
        :documents="documents"
        :loading="isLoading"
        :status-labels="statusLabels"
        :source-labels="sourceLabels"
        @review-counts="reviewCounts = $event"
      ></ai-document-table>

      <transaction-show-modal></transaction-show-modal>
    </div>

    <!-- Upload Form Modal -->
    <ai-document-upload-form
      ref="uploadFormRef"
      @document-created="onDocumentCreated"
    ></ai-document-upload-form>
  </div>
</template>

<script setup>
  import Swal from 'sweetalert2';
  import { nextTick, onMounted, ref } from 'vue';
  import OnboardingCard from '@/dashboard/components/widgets/OnboardingCard.vue';
  import TransactionShowModal from '@/transactions/components/display/Modal.vue';
  import AiDocumentActions from './AiDocumentActions.vue';
  import AiDocumentFilters from './AiDocumentFilters.vue';
  import AiDocumentTable from './AiDocumentTable.vue';
  import AiDocumentUploadForm from './AiDocumentUploadForm.vue';
  import DateRangeFilterCard from '@/shared/ui/date/DateRangeFilterCard.vue';
  import { __ } from '@/shared/lib/i18n';
  import * as toastHelpers from '@/shared/lib/toast';
  import { readDateRangeParams } from '@/shared/lib/date/dateRangeParams';

  const reviewCounts = ref({ autoRecorded: 0, conflicts: 0 });
  const documents = ref([]);
  const statusLabels = ref(window.aiDocumentStatusLabels || {});
  const sourceLabels = ref(window.aiDocumentSourceLabels || {});
  const tableRef = ref(null);
  const uploadFormRef = ref(null);
  const isLoading = ref(false);
  const aiProcessingEnabled =
    window.aiDocumentConfig?.aiProcessingEnabled ?? false;
  const route = window.route;
  const aiSettingsUrl = route('user.ai-settings');

  // Get initial date filters from URL parameters
  const urlParams = new URLSearchParams(window.location.search);
  // Unusable date params are dropped (search runs without them); their warnings are shown on mount
  const receivedDates = readDateRangeParams(urlParams);
  const detectedDates = readDateRangeParams(urlParams, 'detected_');
  const initialDateFrom = ref(receivedDates.dateFrom);
  const initialDateTo = ref(receivedDates.dateTo);
  // Narrows the table to documents awaiting review (?review=auto-recorded|conflicts)
  const initialReview = ref(
    ['auto-recorded', 'conflicts'].includes(urlParams.get('review'))
      ? urlParams.get('review')
      : '',
  );
  // Auto-recorded documents are not in an open status, so a review filter starts without a status filter
  const initialStatus = ref(
    urlParams.get('status') ?? (initialReview.value ? '' : 'unprocessed'),
  );
  const initialSource = ref(urlParams.get('source') || '');
  const initialSearch = ref(urlParams.get('search') || '');
  const hasExplicitDateFilter = Boolean(
    initialDateFrom.value || initialDateTo.value,
  );
  // Explicit dates win over a preset; the default applies only when neither is given
  const initialPreset = ref(
    hasExplicitDateFilter ? null : receivedDates.preset || 'previous90Days',
  );
  const initialDetectedDateFrom = ref(detectedDates.dateFrom);
  const initialDetectedDateTo = ref(detectedDates.dateTo);
  const initialDetectedDatePreset = ref(detectedDates.preset);

  const currentFilters = ref({
    status: initialStatus.value,
    review: initialReview.value,
    source: initialSource.value,
    search: initialSearch.value,
    dateFrom: initialDateFrom.value,
    dateTo: initialDateTo.value,
    datePreset: initialPreset.value,
    detectedDateFrom: initialDetectedDateFrom.value,
    detectedDateTo: initialDetectedDateTo.value,
    detectedDatePreset: initialDetectedDatePreset.value,
  });

  const rebuildUrl = () => {
    const params = new URLSearchParams();

    if (currentFilters.value.status) {
      params.set('status', currentFilters.value.status);
    }

    if (currentFilters.value.source) {
      params.set('source', currentFilters.value.source);
    }

    if (currentFilters.value.search) {
      params.set('search', currentFilters.value.search);
    }

    if (currentFilters.value.datePreset) {
      params.set('date_preset', currentFilters.value.datePreset);
    } else {
      if (currentFilters.value.dateFrom) {
        params.set('date_from', currentFilters.value.dateFrom);
      }

      if (currentFilters.value.dateTo) {
        params.set('date_to', currentFilters.value.dateTo);
      }
    }

    if (currentFilters.value.detectedDatePreset) {
      params.set(
        'detected_date_preset',
        currentFilters.value.detectedDatePreset,
      );
    } else {
      if (currentFilters.value.detectedDateFrom) {
        params.set('detected_date_from', currentFilters.value.detectedDateFrom);
      }

      if (currentFilters.value.detectedDateTo) {
        params.set('detected_date_to', currentFilters.value.detectedDateTo);
      }
    }

    if (currentFilters.value.review) {
      params.set('review', currentFilters.value.review);
    }

    const query = params.toString();
    const nextUrl = `${window.location.pathname}${query ? `?${query}` : ''}`;
    window.history.replaceState('', '', nextUrl);
  };

  onMounted(() => {
    const warnings = [...receivedDates.warnings, ...detectedDates.warnings];
    if (warnings.length > 0) {
      warnings.forEach((message) => toastHelpers.showErrorToast(message));
      rebuildUrl();
    }
  });

  const applyTableFilters = () => {
    tableRef.value?.applyFilters({
      status: currentFilters.value.status,
      source: currentFilters.value.source,
      search: currentFilters.value.search,
      detectedDateFrom: currentFilters.value.detectedDateFrom,
      detectedDateTo: currentFilters.value.detectedDateTo,
      review: currentFilters.value.review,
    });
  };

  const onFiltersUpdated = (filters) => {
    currentFilters.value = { ...currentFilters.value, ...filters };
    applyTableFilters();
    rebuildUrl();
  };

  const normalizeDocuments = (apiDocuments) =>
    apiDocuments.map((document) => ({
      ...document,
      files: document.files || document.ai_document_files || [],
    }));

  const fetchDocuments = async ({ dateFrom, dateTo }) => {
    if (isLoading.value) {
      return;
    }

    isLoading.value = true;

    try {
      const allDocuments = [];
      const perPage = 100;
      let page = 1;
      let lastPage = 1;

      do {
        const response = await window.axios.get(
          route('api.v1.documents.index'),
          {
            params: {
              page,
              per_page: perPage,
              date_from: dateFrom || undefined,
              date_to: dateTo || undefined,
            },
          },
        );

        allDocuments.push(...(response.data?.data || []));
        lastPage = response.data?.meta?.last_page || 1;
        page += 1;
      } while (page <= lastPage);

      documents.value = normalizeDocuments(allDocuments);

      await nextTick();
      applyTableFilters();
    } catch (error) {
      documents.value = [];
      toastHelpers.showErrorToast(
        __('Error while loading AI documents: :errorMessage', {
          errorMessage: error.response?.data?.message || error.message,
        }),
      );
    } finally {
      isLoading.value = false;
    }
  };

  const onDateRangeUpdated = async ({ dateFrom, dateTo, preset }) => {
    currentFilters.value.dateFrom = dateFrom;
    currentFilters.value.dateTo = dateTo;
    currentFilters.value.datePreset = preset || null;
    rebuildUrl();

    await fetchDocuments({ dateFrom, dateTo });
  };

  const onDetectedDateRangeUpdated = ({ dateFrom, dateTo, preset }) => {
    currentFilters.value.detectedDateFrom = dateFrom;
    currentFilters.value.detectedDateTo = dateTo;
    currentFilters.value.detectedDatePreset = preset || null;

    applyTableFilters();

    rebuildUrl();
  };

  const openUploadForm = () => {
    uploadFormRef.value?.show?.();
  };

  const onDocumentCreated = async () => {
    await fetchDocuments({
      dateFrom: currentFilters.value.dateFrom,
      dateTo: currentFilters.value.dateTo,
    });
  };

  const reprocessOpen = async () => {
    const result = await Swal.fire({
      text: __(
        'All open documents (ready for review or failed) will be reprocessed. Their previous extraction data and AI chat history will be removed. Do you want to continue?',
      ),
      icon: 'warning',
      showCancelButton: true,
      cancelButtonText: __('Cancel'),
      confirmButtonText: __('Reprocess'),
      buttonsStyling: false,
      customClass: {
        confirmButton: 'btn btn-warning',
        cancelButton: 'btn btn-secondary ms-3',
      },
    });

    if (!result.isConfirmed) {
      return;
    }

    try {
      const response = await window.axios.post(
        route('api.v1.documents.reprocessOpen'),
      );
      toastHelpers.showSuccessToast(response.data.message);
      await onDocumentCreated();
    } catch (error) {
      toastHelpers.showErrorToast(
        __('Error while reprocessing document: :errorMessage', {
          errorMessage: error.response?.data?.message || error.message,
        }),
      );
    }
  };
</script>
