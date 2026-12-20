/**
 * Show past base-currency amounts in the prices of the year after the latest recorded inflation
 * rate (usually the current year). The rate of a year converts the amounts of that year.
 *
 * The yearly factors are calculated by InflationAdjustmentService (backend). Its factorForYear()
 * must follow the same rules as inflationFactor(). Nothing here changes its input.
 *
 * @typedef {Object} InflationAdjustment
 * @property {number} reference_year The year after the latest recorded one, its factor is 1
 * @property {Object<string, number>} factors Factor by year
 * @property {number[]} missing_years Years between the recorded ones without a rate
 */

export const STORAGE_KEY = 'yaffa.inflationAdjusted';

/** @returns {InflationAdjustment|null} null if the user has no inflation rates */
export function getInflationAdjustment() {
  return globalThis.window?.YAFFA?.userSettings?.inflation ?? null;
}

const firstFactorYear = (adjustment) =>
  Math.min(...Object.keys(adjustment.factors).map(Number));

export function inflationFactor(year, adjustment) {
  if (!adjustment || year >= adjustment.reference_year) {
    return 1;
  }

  // Years before the first factor have no rates, which count as 0%
  return (
    adjustment.factors[year] ?? adjustment.factors[firstFactorYear(adjustment)]
  );
}

/**
 * Years without a rate that affect the adjustment of data starting in `earliestYear`.
 * Without an earliest year, only the gaps between the recorded years are known.
 *
 * @param {number|null} earliestYear
 * @param {InflationAdjustment|null} adjustment
 * @returns {number[]} Ascending
 */
export function uncoveredYears(earliestYear, adjustment) {
  if (!adjustment) {
    return [];
  }
  if (!earliestYear) {
    return [...adjustment.missing_years];
  }

  const years = [];
  for (let year = earliestYear; year < firstFactorYear(adjustment); year++) {
    years.push(year);
  }

  return years.concat(
    adjustment.missing_years.filter((year) => year >= earliestYear),
  );
}

const scale = (value, factor) =>
  value === null || value === undefined ? value : value * factor;

/**
 * Adjust the base-currency values of processed transactions. Amounts in the transaction currency
 * are kept: the reports multiply cashflow_value by the rate, so scaling both would adjust twice.
 */
export function adjustTransactions(transactions, adjustment) {
  if (!adjustment) {
    return transactions;
  }

  return transactions.map((transaction) => {
    const factor =
      transaction.date instanceof Date
        ? inflationFactor(transaction.date.getFullYear(), adjustment)
        : 1;
    if (factor === 1) {
      return transaction;
    }

    return {
      ...transaction,
      currencyRateToBase: scale(transaction.currencyRateToBase, factor),
      transaction_items: transaction.transaction_items?.map((item) => ({
        ...item,
        amount_in_base: scale(item.amount_in_base, factor),
      })),
    };
  });
}

/**
 * Adjust the monthly values of aggregateTransactionsByCategory(). The deposit and withdrawal
 * totals are kept, as they only decide whether a category is income or expense.
 */
export function adjustCategoryData(categoryData, adjustment) {
  if (!adjustment) {
    return categoryData;
  }

  return Object.fromEntries(
    Object.entries(categoryData).map(([name, entry]) => [
      name,
      {
        ...entry,
        values: Object.fromEntries(
          Object.entries(entry.values).map(([month, value]) => [
            month,
            scale(
              value,
              inflationFactor(Number(month.slice(0, 4)), adjustment),
            ),
          ]),
        ),
      },
    ]),
  );
}

/**
 * Adjust the given fields of chart rows. Null values stay null (no data, which is not zero).
 *
 * @param {Array<{period: string}>} rows `period` starts with the year
 * @param {string[]} fields
 * @param {InflationAdjustment|null} adjustment
 */
export function adjustRows(rows, fields, adjustment) {
  if (!adjustment) {
    return rows;
  }

  return rows.map((row) => {
    const factor = inflationFactor(Number(row.period.slice(0, 4)), adjustment);
    const adjusted = { ...row };
    fields.forEach((field) => {
      adjusted[field] = scale(row[field], factor);
    });

    return adjusted;
  });
}

/** Adjust a Map of values keyed by YYYY-MM. */
export function adjustMonthMap(byMonth, adjustment) {
  return new Map(
    [...byMonth].map(([month, value]) => [
      month,
      scale(value, inflationFactor(Number(month.slice(0, 4)), adjustment)),
    ]),
  );
}

/**
 * Lifetime totals to display from a payee or category overview (both versions come from the API).
 *
 * @returns {{paid: string, received: string, adjusted: boolean}}
 */
export function overviewTotals(overview, inflationAdjusted) {
  const adjusted =
    inflationAdjusted && (overview.withdrawal_total_adjusted ?? null) !== null;

  return {
    paid: adjusted
      ? overview.withdrawal_total_adjusted
      : overview.withdrawal_total,
    received: adjusted
      ? overview.deposit_total_adjusted
      : overview.deposit_total,
    adjusted,
  };
}

/** The choice is shared by all reports, and ignored without inflation rates. */
export function loadInflationAdjusted(
  adjustment = getInflationAdjustment(),
  storage = undefined,
) {
  try {
    return (
      adjustment !== null &&
      (storage ?? globalThis.localStorage).getItem(STORAGE_KEY) === '1'
    );
  } catch {
    return false;
  }
}

export function saveInflationAdjusted(value, storage = undefined) {
  try {
    (storage ?? globalThis.localStorage).setItem(
      STORAGE_KEY,
      value ? '1' : '0',
    );
  } catch {
    // storage unavailable: the choice is simply not remembered
  }
}
