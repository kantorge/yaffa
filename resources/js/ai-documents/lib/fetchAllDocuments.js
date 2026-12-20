/**
 * Loads every page of the AI document list.
 *
 * @param {Object} params Filters passed to the index endpoint (date_from, date_to, status, ...)
 * @returns {Promise<Object[]>}
 */
export async function fetchAllDocuments(params = {}) {
  const documents = [];
  let page = 1;
  let lastPage;

  do {
    const response = await window.axios.get(
      window.route('api.v1.documents.index'),
      { params: { ...params, page, per_page: 100 } },
    );

    documents.push(...(response.data?.data || []));
    lastPage = response.data?.meta?.last_page || 1;
    page += 1;
  } while (page <= lastPage);

  return documents.map((document) => ({
    ...document,
    files: document.files || document.ai_document_files || [],
  }));
}
