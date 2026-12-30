import { confirmAction } from '@/shared/lib/confirm';
import { __, toFormattedNumber } from '@/shared/lib/i18n';

const URL = '/api/v1/transactions';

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
    const response = await window.axios.get(URL, { params });
    return response.data.data;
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

    const response = await window.axios.get(URL, {
      params: { ...params, unlimited: 1 },
    });
    return response.data.data;
  }
}
