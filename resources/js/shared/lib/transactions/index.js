import { confirmAction } from '@/shared/lib/confirm';
import { __, toFormattedNumber } from '@/shared/lib/i18n';

const URL = '/api/v1/transactions';

// The response is streamed: if the server fails halfway, it is a broken JSON with status 200, which axios
// returns as a string
async function requestTransactions(params) {
  const response = await window.axios.get(URL, { params });
  if (!Array.isArray(response.data?.data)) {
    throw new Error('Invalid response');
  }
  return response.data.data;
}

/**
 * Load the transactions matching the filters. Above its limit the API returns an error with the number of
 * matches instead of transactions: ask the user whether to load all of them anyway.
 *
 * @param {Object} params Filters of GET /api/v1/transactions.
 * @param {Function} [isCurrent] Returns false once a newer request superseded this one: then nothing is asked.
 * @returns {Promise<Array|null>} The raw transactions, or null if they were not loaded.
 */
export async function fetchTransactions(params, isCurrent = () => true) {
  try {
    return await requestTransactions(params);
  } catch (error) {
    const details = error.response?.data?.error;
    if (details?.code !== 'TOO_MANY_TRANSACTIONS') {
      throw error;
    }
    if (!isCurrent()) {
      return null;
    }

    const { isConfirmed } = await confirmAction(
      __(
        ':count transactions match the filters. Loading all of them may be slow.',
        {
          count: toFormattedNumber(
            details.count,
            window.YAFFA.userSettings.locale,
          ),
        },
      ),
      { icon: 'warning', confirmButtonText: __('Load all') },
    );
    if (!isConfirmed || !isCurrent()) {
      return null;
    }

    return requestTransactions({ ...params, unlimited: 1 });
  }
}
