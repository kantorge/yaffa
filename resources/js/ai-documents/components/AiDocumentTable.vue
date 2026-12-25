<template>
  <div class="card mb-3">
    <div v-if="$slots.header" class="card-header">
      <slot name="header"></slot>
    </div>
    <div class="card-body no-datatable-search">
      <table
        id="ai-document-table"
        ref="tableElement"
        class="table table-striped table-bordered table-hover"
        role="grid"
        aria-label="List of AI documents"
      ></table>
    </div>
  </div>
</template>

<script setup>
  import 'datatables.net-bs5';
  import 'datatables.net-select-bs5';
  import 'datatables-contextual-actions';
  import Swal from 'sweetalert2';
  import { onMounted, onUnmounted, ref, watch } from 'vue';
  import {
    __,
    getDataTablesLanguageOptions,
    toFormattedCurrency,
    toFormattedDate,
    toFormattedDateTime,
    toFormattedNumber,
  } from '@/shared/lib/i18n';
  import * as dataTableHelpers from '@/shared/lib/datatable';
  import * as toastHelpers from '@/shared/lib/toast';
  import { confirmDelete } from '@/shared/lib/confirm';

  const props = defineProps({
    documents: {
      type: Array,
      default: () => [],
    },
    loading: {
      type: Boolean,
      default: false,
    },
    statusLabels: {
      type: Object,
      default: () => ({}),
    },
    sourceLabels: {
      type: Object,
      default: () => ({}),
    },
    // Emit 'finalize' with the document id instead of opening the document page to finalize it
    finalizeInPlace: {
      type: Boolean,
      default: false,
    },
  });

  // 'document-changed': a row action changed or deleted a document on the server
  const emit = defineEmits(['review-counts', 'finalize', 'document-changed']);

  const tableElement = ref(null);
  const table = ref(null);
  const ajaxIsBusy = ref(false);
  // '', 'auto-recorded' (transactions awaiting confirmation) or 'conflicts'
  const reviewFilter = ref('');
  const detectedDateRange = ref({ from: null, to: null });
  const route = window.route;
  const RESIZE_RECALC_DELAY_MS = 100;
  const RECEIVED_AT_FORMAT = {
    year: 'numeric',
    month: 'numeric',
    day: 'numeric',
    hour: 'numeric',
    minute: 'numeric',
  };
  const SOURCE_ICONS = {
    manual_upload: 'fa-regular fa-circle-up',
    received_email: 'fa-regular fa-envelope',
    google_drive: 'fa-brands fa-google-drive',
  };
  const COLUMN_INDEX = {
    status: 1,
    source: 2,
    receivedAt: 3,
    detectedDate: 4,
    detectedPayee: 5,
    detectedAmount: 6,
    detectedAccount: 7,
    linkedTransaction: 8,
  };

  const statusBadgeClass = (status) => {
    switch (status) {
      case 'ready_for_processing':
        return 'bg-info';
      case 'processing':
        return 'bg-primary';
      case 'processing_failed':
        return 'bg-danger';
      case 'ready_for_review':
      case 'awaiting_itemization':
        return 'bg-warning';
      case 'finalized':
      case 'auto_recorded':
        return 'bg-success';
      default:
        return 'bg-secondary';
    }
  };

  // The transaction the document created, or the one it was closed against as a duplicate or conflict
  const getLinkedTransactionId = (document) =>
    document?.transaction?.id ??
    document?.origins?.find((origin) =>
      ['duplicate_of', 'conflicts_with'].includes(origin.relation),
    )?.transaction_id ??
    null;

  // The not yet reviewed origin of a given relation: an auto-recorded transaction awaiting confirmation
  // ('created') or a receipt contradicting one ('conflicts_with')
  const getUnreviewedOrigin = (document, relation) =>
    document?.origins?.find(
      (origin) => origin.relation === relation && !origin.reviewed_at,
    ) ?? null;

  const getTitle = (document) => {
    if (document.received_mail?.subject) {
      return document.received_mail.subject;
    }

    if (document.files && document.files.length > 0) {
      return document.files[0].file_name;
    }

    return __('Document #:id', { id: document.id });
  };

  const escapeHtml = (value) => {
    return String(value ?? '')
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#039;');
  };

  const isUnidentified = (value) =>
    value === null || typeof value === 'undefined' || value === '';

  const normalizeDateForFilter = (value) => {
    if (!value) {
      return null;
    }

    if (value instanceof Date) {
      if (Number.isNaN(value.getTime())) {
        return null;
      }

      return value.toISOString().slice(0, 10);
    }

    const strValue = String(value).trim();
    if (/^\d{4}-\d{2}-\d{2}$/.test(strValue)) {
      return strValue;
    }

    const parsedDate = new Date(strValue);
    if (Number.isNaN(parsedDate.getTime())) {
      return null;
    }

    return parsedDate.toISOString().slice(0, 10);
  };

  const toDisplayDate = (isoDate) => {
    if (!isoDate) {
      return `<span class="not-set">${escapeHtml(__('Not set'))}</span>`;
    }

    return toFormattedDate(
      isoDate,
      window.YAFFA.userSettings.locale,
      isoDate,
      true,
    );
  };

  const getDraftData = (document) => document?.processed_transaction_data || {};
  const getRawData = (document) => getDraftData(document)?.raw || {};
  const getMatchedEntities = (document) =>
    getDraftData(document)?.matched_entities || {};

  const getDraftTransactionType = (document) => {
    const draftData = getDraftData(document);
    const rawData = getRawData(document);

    return rawData.transaction_type || draftData.transaction_type || null;
  };

  const isStandardDocument = (document) =>
    getDraftData(document)?.config_type === 'standard';
  const isTransferDocument = (document) =>
    getDraftTransactionType(document) === 'transfer';

  const getDetectedTransactionDate = (document) => {
    const draftData = getDraftData(document);
    const rawData = getRawData(document);

    return normalizeDateForFilter(draftData.date || rawData.date || null);
  };

  const renderMatchHint = ({ isMatched }) => {
    if (isMatched) {
      return `
        <span class="text-muted small ms-1" title="${escapeHtml(__('Matched database entity'))}">
          <i class="fa fa-check-circle text-success"></i>
        </span>`;
    }

    return `
      <span class="badge bg-secondary ms-1" title="${escapeHtml(__('Using extracted text'))}">
        ${escapeHtml(__('Text'))}
      </span>`;
  };

  const renderMatchedEntity = ({
    rawValue,
    matchedEntity,
    allowLink = true,
  }) => {
    if (matchedEntity?.matched) {
      const label = matchedEntity?.name || rawValue;
      const name = escapeHtml(label || __('Not set'));
      const hint = renderMatchHint({ isMatched: true });

      if (allowLink && matchedEntity.url) {
        const url = escapeHtml(matchedEntity.url);
        return `<a href="${url}" target="_blank" rel="noopener noreferrer"${label ? '' : ' class="not-set"'}>${name}</a>${hint}`;
      }

      return `<span${label ? '' : ' class="not-set"'}>${name}</span>${hint}`;
    }

    if (isUnidentified(rawValue)) {
      return `<span class="not-set">${escapeHtml(__('Not set'))}</span>`;
    }

    return `<span>${escapeHtml(rawValue)}</span>${renderMatchHint({ isMatched: false })}`;
  };

  const getDetectedPayeeForSearch = (document) => {
    if (!isStandardDocument(document) || isTransferDocument(document)) {
      return '';
    }

    const rawData = getRawData(document);
    const matchedEntities = getMatchedEntities(document);

    return matchedEntities.payee?.name || rawData.payee || '';
  };

  const renderDetectedPayee = (_value, type, row) => {
    if (type !== 'display') {
      return row.detected_payee_search || '';
    }

    if (!isStandardDocument(row) || isTransferDocument(row)) {
      return `<span class="not-set">${escapeHtml(__('Not set'))}</span>`;
    }

    const rawData = getRawData(row);
    const matchedEntities = getMatchedEntities(row);
    const matchedPayee = matchedEntities?.payee;

    // If matched entity exists with matched flag
    if (matchedPayee?.matched) {
      const label = matchedPayee?.name || rawData?.payee;
      const name = escapeHtml(label || __('Not set'));
      const hint = renderMatchHint({ isMatched: true });
      const cls = label ? '' : ' class="not-set"';

      if (matchedPayee.url) {
        const url = escapeHtml(matchedPayee.url);
        return `<a href="${url}" target="_blank" rel="noopener noreferrer"${cls}>${name}</a>${hint}`;
      }

      return `<span${cls}>${name}</span>${hint}`;
    }

    // No match - fall back to raw value or "Not set"
    if (isUnidentified(rawData?.payee)) {
      return `<span class="not-set">${escapeHtml(__('Not set'))}</span>`;
    }

    return `<span>${escapeHtml(rawData.payee)}</span>${renderMatchHint({ isMatched: false })}`;
  };

  const getDetectedAmountForSearch = (document) => {
    if (!isStandardDocument(document)) {
      return '';
    }

    const rawData = getRawData(document);

    return isUnidentified(rawData.amount) ? '' : String(rawData.amount);
  };

  const renderDetectedAmount = (_value, type, row) => {
    if (type !== 'display') {
      return row.detected_amount_search || '';
    }

    if (!isStandardDocument(row)) {
      return `<span class="not-set">${escapeHtml(__('Not set'))}</span>`;
    }

    if (isUnidentified(row.detected_amount_search)) {
      return `<span class="not-set">${escapeHtml(__('Not set'))}</span>`;
    }

    const locale = window.YAFFA.userSettings.locale;
    const currency = String(getRawData(row).currency ?? '')
      .trim()
      .toUpperCase();
    let formatted;

    try {
      formatted = currency
        ? toFormattedCurrency(row.detected_amount_search, locale, {
            iso_code: currency,
          })
        : toFormattedNumber(row.detected_amount_search, locale);
    } catch {
      // Not a valid ISO 4217 code: fall back to a plain number
      formatted = toFormattedNumber(row.detected_amount_search, locale);
    }

    // Keep grouping spaces (and the currency symbol) on one line
    return `<span class="text-nowrap">${escapeHtml(formatted)}</span>`;
  };

  const getDetectedAccountForSearch = (document) => {
    const rawData = getRawData(document);
    const matchedEntities = getMatchedEntities(document);

    if (isTransferDocument(document)) {
      const fromValue =
        matchedEntities.account_from?.name || rawData.account_from || '';
      const toValue =
        matchedEntities.account_to?.name || rawData.account_to || '';

      return [fromValue, toValue].filter(Boolean).join(' -> ');
    }

    return matchedEntities.account?.name || rawData.account || '';
  };

  const renderDetectedAccount = (_value, type, row) => {
    if (type !== 'display') {
      return row.detected_account_search || '';
    }

    const rawData = getRawData(row);
    const matchedEntities = getMatchedEntities(row);

    if (isTransferDocument(row)) {
      const fromHtml = renderMatchedEntity({
        rawValue: rawData.account_from,
        matchedEntity: matchedEntities.account_from,
      });
      const toHtml = renderMatchedEntity({
        rawValue: rawData.account_to,
        matchedEntity: matchedEntities.account_to,
      });

      return `
        <div class="detected-account-pair">
          <div><span class="text-muted me-1">${escapeHtml(__('From'))}:</span>${fromHtml}</div>
          <div><span class="text-muted me-1">${escapeHtml(__('To'))}:</span>${toHtml}</div>
        </div>`;
    }

    return renderMatchedEntity({
      rawValue: rawData.account,
      matchedEntity: matchedEntities.account,
    });
  };

  const prepareDocument = (document) => {
    const detectedDate = getDetectedTransactionDate(document);

    return {
      ...document,
      created_at: document.created_at ? new Date(document.created_at) : null,
      display_title: getTitle(document),
      needs_confirmation: Boolean(getUnreviewedOrigin(document, 'created')),
      has_conflict: Boolean(getUnreviewedOrigin(document, 'conflicts_with')),
      detected_transaction_date: detectedDate,
      detected_payee_search: getDetectedPayeeForSearch(document),
      detected_amount_search: getDetectedAmountForSearch(document),
      detected_account_search: getDetectedAccountForSearch(document),
    };
  };

  const prepareDocuments = (documents) =>
    documents.map((document) => prepareDocument(document));

  const updateRow = (row, updates) => {
    const data = row.data();
    row.data({ ...data, ...updates }).invalidate();
  };

  const emitReviewCounts = () => {
    const rows = table.value.rows().data().toArray();

    emit('review-counts', {
      autoRecorded: rows.filter((row) => row.needs_confirmation).length,
      conflicts: rows.filter((row) => row.has_conflict).length,
    });
  };

  const withReviewedOrigins = (document, originIds, status = document.status) =>
    prepareDocument({
      ...document,
      status,
      origins: document.origins.map((origin) =>
        originIds.includes(origin.id)
          ? { ...origin, reviewed_at: new Date().toISOString() }
          : origin,
      ),
    });

  const showReviewError = (error) =>
    toastHelpers.showErrorToast(
      __('Error while reviewing document: :errorMessage', {
        errorMessage: error.response?.data?.message || error.message,
      }),
    );

  // Closes the unreviewed origin of the given relation; optionally dismisses the receipt first
  const reviewOrigin = async (row, relation, dismiss = false) => {
    if (ajaxIsBusy.value) {
      return;
    }

    const document = row.data();
    const origin = getUnreviewedOrigin(document, relation);

    if (!origin) {
      return;
    }

    ajaxIsBusy.value = true;

    try {
      if (dismiss) {
        await window.axios.post(
          route('api.v1.documents.dismiss', { aiDocument: document.id }),
        );
      }

      await window.axios.post(
        route('api.v1.transaction-origins.review', { origin: origin.id }),
      );

      row
        .data(
          withReviewedOrigins(
            document,
            [origin.id],
            dismiss ? 'dismissed' : document.status,
          ),
        )
        .invalidate();
      table.value.draw(false);
      emitReviewCounts();
      toastHelpers.showSuccessToast(
        relation === 'created'
          ? __('Transaction marked as checked')
          : __('Conflict resolved'),
      );
      emit('document-changed');
    } catch (error) {
      showReviewError(error);
    } finally {
      ajaxIsBusy.value = false;
    }
  };

  // Confirms every auto-recorded transaction the current filters leave visible
  const confirmAllShown = async () => {
    if (ajaxIsBusy.value || !table.value) {
      return;
    }

    const originIds = table.value
      .rows({ search: 'applied' })
      .data()
      .toArray()
      .map((document) => getUnreviewedOrigin(document, 'created')?.id)
      .filter(Boolean);

    if (originIds.length === 0) {
      return;
    }

    ajaxIsBusy.value = true;

    try {
      await window.axios.post(route('api.v1.transaction-origins.review-many'), {
        ids: originIds,
      });

      table.value
        .rows((_index, document) =>
          originIds.includes(getUnreviewedOrigin(document, 'created')?.id),
        )
        .every(function () {
          this.data(withReviewedOrigins(this.data(), originIds)).invalidate();
        });
      table.value.draw(false);
      emitReviewCounts();
      toastHelpers.showSuccessToast(
        __(':count transactions marked as checked', {
          count: originIds.length,
        }),
      );
      emit('document-changed');
    } catch (error) {
      showReviewError(error);
    } finally {
      ajaxIsBusy.value = false;
    }
  };

  const reprocessDocument = (documentId, row) => {
    if (ajaxIsBusy.value) {
      return;
    }

    Swal.fire({
      text: __(
        'Reprocessing will remove the previous extraction data and AI chat history. Do you want to continue?',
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
    }).then((result) => {
      if (!result.isConfirmed) {
        return;
      }

      ajaxIsBusy.value = true;

      window.axios
        .post(
          window.route('api.v1.documents.reprocess', {
            aiDocument: documentId,
          }),
        )
        .then((response) => {
          updateRow(
            row,
            prepareDocument({
              ...row.data(),
              status: response.data.status,
              processed_transaction_data: null,
            }),
          );
          toastHelpers.showSuccessToast(response.data.message);
          emit('document-changed');
        })
        .catch((error) => {
          toastHelpers.showErrorToast(
            __('Error while reprocessing document: :errorMessage', {
              errorMessage: error.response?.data?.message || error.message,
            }),
          );
        })
        .finally(() => {
          ajaxIsBusy.value = false;
        });
    });
  };

  const deleteDocument = (documentId, row) => {
    if (ajaxIsBusy.value) {
      return;
    }

    ajaxIsBusy.value = true;

    confirmDelete(__('Are you sure you want to delete this document?'), {
      confirmButtonText: __('Delete'),
    }).then((result) => {
      if (!result.isConfirmed) {
        ajaxIsBusy.value = false;
        return;
      }

      window.axios
        .delete(
          route('api.v1.documents.destroy', {
            aiDocument: documentId,
          }),
        )
        .then(() => {
          row.remove().draw();
          toastHelpers.showSuccessToast(__('Document deleted'));
          emit('document-changed');
        })
        .catch((error) => {
          toastHelpers.showErrorToast(
            __('Error while deleting document: :errorMessage', {
              errorMessage: error.response?.data?.message || error.message,
            }),
          );
        })
        .finally(() => {
          ajaxIsBusy.value = false;
        });
    });
  };

  const canDismiss = (status) =>
    ['ready_for_review', 'processing_failed'].includes(status);

  const dismissDocument = (documentId, row) => {
    if (ajaxIsBusy.value) {
      return;
    }

    ajaxIsBusy.value = true;

    window.axios
      .post(route('api.v1.documents.dismiss', { aiDocument: documentId }))
      .then((response) => {
        updateRow(row, { status: response.data.status });
        table.value.draw(false);
        emitReviewCounts();
        toastHelpers.showSuccessToast(response.data.message);
        emit('document-changed');
      })
      .catch((error) => {
        toastHelpers.showErrorToast(
          __('Error while dismissing document: :errorMessage', {
            errorMessage: error.response?.data?.error || error.message,
          }),
        );
      })
      .finally(() => {
        ajaxIsBusy.value = false;
      });
  };

  const canReprocess = (status) =>
    ['ready_for_review', 'processing_failed', 'dismissed'].includes(status);

  const recalculateTableLayout = () => {
    if (!table.value) {
      return;
    }

    table.value.columns.adjust();

    if (table.value.responsive && table.value.responsive.recalc) {
      table.value.responsive.recalc();
    }

    table.value.draw(false);
  };

  const refreshRows = (documents) => {
    if (!table.value) {
      return;
    }

    const data = prepareDocuments(documents || []);
    table.value.clear();
    table.value.rows.add(data);
    table.value.draw(false);
    emitReviewCounts();

    window.requestAnimationFrame(() => {
      recalculateTableLayout();
      window.setTimeout(() => {
        recalculateTableLayout();
      }, 120);
    });
  };

  const detectedDateRangeFilterFn = (settings, _searchData, dataIndex) => {
    if (!tableElement.value || settings.table !== tableElement.value) {
      return true;
    }

    const from = detectedDateRange.value.from;
    const to = detectedDateRange.value.to;

    if (!from && !to) {
      return true;
    }

    const rowData = settings.aoData?.[dataIndex]?._aData;
    const rowDate = rowData?.detected_transaction_date || null;

    if (!rowDate) {
      return false;
    }

    if (from && rowDate < from) {
      return false;
    }

    if (to && rowDate > to) {
      return false;
    }

    return true;
  };

  const reviewFilterFn = (settings, _searchData, _dataIndex, rowData) => {
    if (!tableElement.value || settings.table !== tableElement.value) {
      return true;
    }

    if (reviewFilter.value === 'auto-recorded') {
      return Boolean(rowData?.needs_confirmation);
    }

    if (reviewFilter.value === 'conflicts') {
      return Boolean(rowData?.has_conflict);
    }

    return true;
  };

  onMounted(() => {
    const data = prepareDocuments(props.documents);

    table.value = window.$(tableElement.value).DataTable({
      language: getDataTablesLanguageOptions() || undefined,
      data,
      columns: [
        {
          data: 'display_title',
          title: __('Title'),
          render: (value, type, row) => {
            if (type !== 'display') {
              return value;
            }

            return `<a href="${route('ai-documents.show', {
              aiDocument: row.id,
            })}" title="${escapeHtml(value)}" class="ai-document-title-link">${escapeHtml(value)}</a>`;
          },
          type: 'html',
        },
        {
          data: 'status',
          title: __('Status'),
          render: (value, type, row) => {
            if (type === 'filter') {
              return props.statusLabels[value] || value;
            }

            const label = props.statusLabels[value] || value;
            let html = `<span class="badge ${statusBadgeClass(value)}">${label}</span>`;

            if (type === 'display' && row.needs_confirmation) {
              html += ` <button type="button" class="badge bg-warning border-0 confirm-origin" title="${escapeHtml(__("Click once it's correct, fixed or not"))}"><span class="confirm-label">${escapeHtml(__('Needs checking'))}</span><i class="fa fa-spinner fa-spin"></i></button>`;
            }

            if (type === 'display' && row.has_conflict) {
              html += ` <span class="badge bg-danger" title="${escapeHtml(__('The items of this document differ from the automatically recorded transaction.'))}">${escapeHtml(__('Conflict'))}</span>`;
            }

            return html;
          },
        },
        {
          data: 'source_type',
          title: __('Source'),
          render: (value, type) => {
            const label = props.sourceLabels[value] || value;

            if (type !== 'display') {
              return label;
            }

            const icon = SOURCE_ICONS[value] || 'fa-solid fa-file';

            return `<i class="${icon} fa-fw fa-lg text-secondary" title="${escapeHtml(label)}" aria-label="${escapeHtml(label)}"></i>`;
          },
          className: 'text-center',
        },
        {
          data: 'created_at',
          title: __('Received at'),
          render: (value, type) => {
            if (type === 'display' && value) {
              return toFormattedDateTime(
                value,
                window.YAFFA.userSettings.locale,
                '',
                RECEIVED_AT_FORMAT,
              );
            }

            return value;
          },
          className: 'dt-nowrap',
          type: 'date',
        },
        {
          data: 'detected_transaction_date',
          title: __('Detected date'),
          render: (value, type) => {
            if (type === 'display') {
              return toDisplayDate(value);
            }

            return value || '';
          },
          className: 'dt-nowrap',
          type: 'date',
        },
        {
          data: 'detected_payee_search',
          title: __('Detected payee'),
          render: renderDetectedPayee,
          type: 'html',
        },
        {
          data: 'detected_amount_search',
          title: __('Detected amount'),
          render: renderDetectedAmount,
          className: 'dt-nowrap',
        },
        {
          data: 'detected_account_search',
          title: __('Detected account'),
          render: renderDetectedAccount,
          type: 'html',
        },
        {
          data: 'transaction',
          title: __('Linked transaction'),
          render: (_value, _type, row) => {
            const transactionId = getLinkedTransactionId(row);

            if (!transactionId) {
              return `<span class="not-set">${escapeHtml(__('Not set'))}</span>`;
            }

            // The shared 'busy' class (set by initializeQuickViewButton) reveals the spinner
            return `<button type="button" class="btn btn-xs btn-outline-success transaction-quickview" data-id="${escapeHtml(transactionId)}" title="${escapeHtml(__('Quick view'))}">#${escapeHtml(transactionId)} <i class="fa fa-fw fa-spinner fa-spin"></i></button>`;
          },
          className: 'dt-nowrap',
          orderable: false,
          searchable: false,
        },
        {
          title: __('Actions'),
          defaultContent: '',
          render: () => {
            return (
              '<i class="hover-icon fa fa-fw fa-ellipsis-vertical" title="' +
              __('Actions') +
              '"></i>'
            );
          },
          className: 'text-center',
          orderable: false,
          searchable: false,
        },
      ],
      order: [[COLUMN_INDEX.receivedAt, 'desc']],
      autoWidth: false,
      deferRender: true,
      // Fills the window, next to the long column of filters
      scrollY: 'max(650px, calc(100vh - 18rem))',
      scrollCollapse: true,
      stateSave: false,
      processing: true,
      paging: false,
      responsive: true,
      select: {
        select: true,
        info: false,
        style: 'os',
      },
    });

    window.$.fn.dataTable.ext.search.push(detectedDateRangeFilterFn);
    window.$.fn.dataTable.ext.search.push(reviewFilterFn);
    emitReviewCounts();

    table.value.contextualActions({
      contextMenuClasses: ['text-primary'],
      deselectAfterAction: true,
      contextMenu: {
        enabled: true,
        isMulti: false,
        headerRenderer: (selectedRows) => selectedRows[0].display_title,
        triggerButtonSelector: '.hover-icon',
      },
      buttonList: {
        enabled: false,
      },
      items: [
        {
          type: 'option',
          title: __('Show details'),
          iconClass: 'fa fa-fw fa-search',
          contextMenuClasses: ['text-success fw-bold'],
          action: (selectedRows) => {
            window.location.href = route('ai-documents.show', {
              aiDocument: selectedRows[0].id,
            });
          },
        },
        {
          type: 'option',
          title: __('Open linked transaction'),
          iconClass: 'fa fa-fw fa-eye',
          contextMenuClasses: ['text-info fw-bold'],
          isHidden: (row) => !getLinkedTransactionId(row),
          action: (selectedRows) => {
            const transactionId = getLinkedTransactionId(selectedRows[0]);

            if (transactionId) {
              dataTableHelpers.triggerTransactionQuickView(transactionId);
            }
          },
        },
        {
          type: 'option',
          title: __('Mark as checked'),
          iconClass: 'fa fa-fw fa-check',
          contextMenuClasses: ['text-success fw-bold'],
          isHidden: (row) => !row.needs_confirmation,
          isDisabled: () => ajaxIsBusy.value,
          action: (selectedRows) => {
            const row = table.value.row(
              (idx, data) => data.id === selectedRows[0].id,
            );
            reviewOrigin(row, 'created');
          },
        },
        {
          type: 'option',
          title: __('Keep transaction, discard receipt'),
          iconClass: 'fa fa-fw fa-ban',
          contextMenuClasses: ['text-danger fw-bold'],
          isHidden: (row) =>
            !row.has_conflict || row.status !== 'ready_for_review',
          isDisabled: () => ajaxIsBusy.value,
          action: (selectedRows) => {
            const row = table.value.row(
              (idx, data) => data.id === selectedRows[0].id,
            );
            reviewOrigin(row, 'conflicts_with', true);
          },
        },
        {
          type: 'option',
          title: __('Keep both, decide on the receipt later'),
          iconClass: 'fa fa-fw fa-check-double',
          contextMenuClasses: ['text-success fw-bold'],
          isHidden: (row) => !row.has_conflict,
          isDisabled: () => ajaxIsBusy.value,
          action: (selectedRows) => {
            const row = table.value.row(
              (idx, data) => data.id === selectedRows[0].id,
            );
            reviewOrigin(row, 'conflicts_with');
          },
        },
        {
          type: 'option',
          title: __('Finalize transaction'),
          iconClass: 'fa fa-fw fa-edit',
          contextMenuClasses: ['text-primary fw-bold'],
          isHidden: (row) => row.status !== 'ready_for_review',
          action: (selectedRows) => {
            if (props.finalizeInPlace) {
              emit('finalize', selectedRows[0].id);
              return;
            }

            // The draft is built in the viewer, which opens the finalize form on load
            window.location.href = route('ai-documents.show', {
              aiDocument: selectedRows[0].id,
              finalize: 1,
            });
          },
        },
        {
          type: 'option',
          title: __('Dismiss document'),
          iconClass: 'fa fa-fw fa-ban',
          contextMenuClasses: ['text-secondary fw-bold'],
          isHidden: (row) => !canDismiss(row.status),
          isDisabled: () => ajaxIsBusy.value,
          action: (selectedRows) => {
            const row = table.value.row(
              (idx, data) => data.id === selectedRows[0].id,
            );
            dismissDocument(selectedRows[0].id, row);
          },
        },
        {
          type: 'divider',
        },
        {
          type: 'option',
          title: __('Reprocess document'),
          iconClass: 'fa fa-fw fa-repeat',
          contextMenuClasses: ['text-warning fw-bold'],
          isHidden: (row) => !canReprocess(row.status),
          action: (selectedRows) => {
            const row = table.value.row(
              (idx, data) => data.id === selectedRows[0].id,
            );
            reprocessDocument(selectedRows[0].id, row);
          },
        },
        {
          type: 'divider',
        },
        {
          type: 'option',
          title: __('Delete document'),
          iconClass: 'fa fa-trash',
          contextMenuClasses: ['text-danger fw-bold'],
          isDisabled: () => ajaxIsBusy.value,
          action: (selectedRows) => {
            const row = table.value.row(
              (idx, data) => data.id === selectedRows[0].id,
            );
            deleteDocument(selectedRows[0].id, row);
          },
        },
      ],
    });

    dataTableHelpers.initializeQuickViewButton('#ai-document-table');

    window
      .$('#ai-document-table')
      .on('click', 'button.confirm-origin', (event) => {
        if (ajaxIsBusy.value) {
          return;
        }

        // Swap the label for the spinner (shown by the 'busy' class) until the request settles
        const button = window.$(event.currentTarget);
        button.addClass('busy').find('.confirm-label').addClass('d-none');

        reviewOrigin(
          table.value.row(event.currentTarget.closest('tr')),
          'created',
        ).finally(() => {
          button
            .removeClass('busy')
            .find('.confirm-label')
            .removeClass('d-none');
        });
      });
    window.addEventListener('transactionOriginReviewed', onOriginReviewed);

    window.requestAnimationFrame(() => {
      recalculateTableLayout();
    });

    window.addEventListener('resize', handleWindowResize);
  });

  // The transaction was confirmed elsewhere (e.g. in the transaction modal)
  const onOriginReviewed = (event) => {
    table.value
      .rows((_index, document) =>
        document.origins?.some((origin) => origin.id === event.detail.id),
      )
      .every(function () {
        this.data(
          withReviewedOrigins(this.data(), [event.detail.id]),
        ).invalidate();
      });
    table.value.draw(false);
    emitReviewCounts();
  };

  const handleWindowResize = () => {
    window.setTimeout(() => {
      recalculateTableLayout();
    }, RESIZE_RECALC_DELAY_MS);
  };

  const escapeRegex = (str) => {
    return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  };

  // Statuses nothing is waiting on any more, see App\Enums\AiDocumentStatus::terminal()
  const TERMINAL_STATUSES = [
    'finalized',
    'auto_recorded',
    'duplicate',
    'dismissed',
  ];

  // 'unprocessed' is a pseudo status matching every status that is not terminal
  const statusFilterPattern = (status) => {
    if (!status) {
      return '';
    }

    const labels =
      status === 'unprocessed'
        ? Object.entries(props.statusLabels)
            .filter(([key]) => !TERMINAL_STATUSES.includes(key))
            .map(([, label]) => label)
        : [props.statusLabels[status] || status];

    return `^(${labels.map(escapeRegex).join('|')})$`;
  };

  const applyFilters = ({
    status,
    source,
    search,
    detectedDateFrom,
    detectedDateTo,
    review,
  }) => {
    if (!table.value) {
      return;
    }

    reviewFilter.value = review || '';

    const sourceValue = source ? props.sourceLabels[source] || source : '';

    // Use exact match with regex for status and source filters
    table.value.column(COLUMN_INDEX.status).search(
      statusFilterPattern(status),
      true, // regex
      false, // smart
      true, // case insensitive
    );

    table.value.column(COLUMN_INDEX.source).search(
      sourceValue ? `^${escapeRegex(sourceValue)}$` : '',
      true, // regex
      false, // smart
      true, // case insensitive
    );

    detectedDateRange.value = {
      from: normalizeDateForFilter(detectedDateFrom),
      to: normalizeDateForFilter(detectedDateTo),
    };

    table.value.search(search || '');
    table.value.draw();

    recalculateTableLayout();
  };

  watch(
    () => props.documents,
    (newDocuments) => {
      refreshRows(newDocuments);
    },
    { deep: true },
  );

  watch(
    () => props.loading,
    (isLoading) => {
      if (!table.value) {
        return;
      }

      table.value.processing(isLoading);
    },
  );

  onUnmounted(() => {
    window.removeEventListener('resize', handleWindowResize);
    window.removeEventListener('transactionOriginReviewed', onOriginReviewed);

    const dateFilterIndex = window.$.fn.dataTable.ext.search.indexOf(
      detectedDateRangeFilterFn,
    );

    if (dateFilterIndex > -1) {
      window.$.fn.dataTable.ext.search.splice(dateFilterIndex, 1);
    }

    const reviewFilterIndex =
      window.$.fn.dataTable.ext.search.indexOf(reviewFilterFn);

    if (reviewFilterIndex > -1) {
      window.$.fn.dataTable.ext.search.splice(reviewFilterIndex, 1);
    }
  });

  defineExpose({ applyFilters, confirmAllShown });
</script>

<style scoped>
  .ai-document-title-link {
    display: inline-block;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    vertical-align: bottom;
  }

  .detected-account-pair {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
  }
</style>
