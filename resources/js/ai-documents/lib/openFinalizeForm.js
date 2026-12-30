import { __ } from '@/shared/lib/i18n';
import * as toastHelpers from '@/shared/lib/toast';

// Standard drafts (AI documents, templates) with more items than this open in the full page form instead of the
// modal: longer item lists do not fit in it
const MAX_ITEMS_IN_MODAL = 5;

// Bootstrap's lg breakpoint: the standard form modal does not show the form on smaller screens
const MODAL_FORM_MEDIA_QUERY = '(min-width: 992px)';

/**
 * Whether the draft can be opened in the form modal, instead of the full page form.
 *
 * @param {Object} draft
 * @returns {boolean}
 */
export const fitsInModal = (draft) =>
  draft.config_type !== 'standard' ||
  (draft.transaction_items.length <= MAX_ITEMS_IN_MODAL &&
    window.matchMedia(MODAL_FORM_MEDIA_QUERY).matches);

/**
 * Posts the draft to the full page transaction form, which returns to the current page by default.
 *
 * @param {Object} draft
 * @param {number} aiDocumentId
 */
const submitToStandaloneForm = (draft, aiDocumentId) => {
  const csrfToken =
    window.csrfToken ||
    window.document
      .querySelector('meta[name="csrf-token"]')
      ?.getAttribute('content');

  if (!csrfToken) {
    toastHelpers.showErrorToast(__('Could not open the finalize view.'));
    return;
  }

  const form = window.document.createElement('form');
  form.method = 'POST';

  const callbackValue =
    new URLSearchParams(window.location.search).get('callback') || 'back';
  const targetUrl = new URL(
    window.route('transactions.createFromDraft'),
    window.location.origin,
  );
  targetUrl.searchParams.set('callback', callbackValue);

  form.action = targetUrl.toString();
  form.style.display = 'none';

  const addHiddenField = (name, value) => {
    const input = window.document.createElement('input');
    input.type = 'hidden';
    input.name = name;
    input.value = value;
    form.appendChild(input);
  };

  addHiddenField('_token', csrfToken);
  addHiddenField('transaction', JSON.stringify(draft));

  if (aiDocumentId) {
    addHiddenField('ai_document_id', String(aiDocumentId));
  }

  window.document.body.appendChild(form);
  form.submit();
};

/**
 * Opens the transaction form to finalize an AI document's draft: the form modal (which must be mounted on the
 * page, listening to 'initiateCreateFromDraft'), or the full page form for standard drafts with many items
 * or on small screens.
 *
 * @param {Object} draftData The document's processed_transaction_data, as enriched by the document API's show action
 * @param {number} aiDocumentId
 */
export function openFinalizeForm(draftData, aiDocumentId) {
  // Deep copy, so the form does not mutate the document's data
  const draft = JSON.parse(JSON.stringify(draftData || {}));

  draft.config = draft.config || {};
  draft.transaction_items = Array.isArray(draft.transaction_items)
    ? draft.transaction_items
    : [];

  if (!fitsInModal(draft)) {
    submitToStandaloneForm(draft, aiDocumentId);
    return;
  }

  window.dispatchEvent(
    new CustomEvent('initiateCreateFromDraft', {
      detail: {
        type: draft.config_type || 'standard',
        transaction: draft,
        aiDocumentId,
      },
    }),
  );
}
