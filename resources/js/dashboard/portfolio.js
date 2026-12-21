/**
 * The investment portfolio, as the portfolio widgets show it. A value counts in totals, shares and charts only
 * if it is known and above zero: a missing price or exchange rate, and a negative quantity, cannot be part of
 * a share. Such values are listed, and the total is marked as incomplete.
 */
export const counts = (value) => value !== null && value > 0;

/** Whether a value is left out of the total for a reason the user should know (a zero value changes nothing) */
export const isLeftOut = (value) => value === null || value < 0;

// Known values first, the largest first; unknown values last, in the given order
const byValue = (a, b) =>
  (a.value === null) - (b.value === null) || (b.value ?? 0) - (a.value ?? 0);

/**
 * @param {Array} rows Data of investments.summary
 * @returns {Array} Held investments, the most valuable first. Values are numbers in the base currency, or null.
 */
export function toHoldings(rows) {
  const toNumber = (value) => (value === null ? null : Number(value));

  return rows
    .filter(({ quantity }) => Number(quantity) !== 0)
    .map((row) => ({
      id: row.id,
      name: row.name,
      price: row.price,
      group: { id: row.investment_group.id, name: row.investment_group.name },
      value: toNumber(row.value_base),
      accounts: row.holdings.map((holding) => ({
        id: holding.account_id,
        name: holding.account_name,
        quantity: Number(holding.quantity),
      })),
    }))
    .sort(byValue);
}

/**
 * Sum the values that count by key, for a pie chart.
 *
 * @param {Array<{key: *, name: string, value: number|null}>} items
 * @returns {{slices: Array<{name: string, value: number}>, total: number, incomplete: boolean}} Slices, the
 *   largest first
 */
export function toSlices(items) {
  const slices = new Map();
  items
    .filter(({ value }) => counts(value))
    .forEach(({ key, name, value }) => {
      const slice = slices.get(key) ?? { name, value: 0 };
      slice.value += value;
      slices.set(key, slice);
    });

  return {
    slices: [...slices.values()].sort(byValue),
    total: [...slices.values()].reduce((sum, { value }) => sum + value, 0),
    incomplete: items.some(({ value }) => isLeftOut(value)),
  };
}

/**
 * @param {number} share Between 0 and 1
 * @param {string} locale
 * @returns {string} A percentage with one decimal; "<0.1%" instead of a zero that is not one
 */
export function formatShare(share, locale) {
  const format = (value) =>
    new Intl.NumberFormat(locale, {
      style: 'percent',
      maximumFractionDigits: 1,
    }).format(value);

  return share > 0 && share < 0.0005 ? `<${format(0.001)}` : format(share);
}

/**
 * The value of each investment by account, for toSlices(). An account can hold a negative quantity if more was
 * sold or removed there than it held, which is a data error. As it is not known which holding that quantity
 * belongs to, the value of the investment is split over the accounts with a positive quantity, in proportion to
 * it. So the total stays the same as that of the investments.
 *
 * @param {Array} investments See toHoldings()
 * @returns {{items: Array, split: boolean}} split: whether a negative quantity had to be split
 */
export function toAccountItems(investments) {
  let split = false;

  const items = investments.flatMap(({ value, accounts }) => {
    if (!counts(value)) {
      // Never a slice, but toSlices() tells that it was left out
      return [{ key: null, name: '', value }];
    }

    const holding = accounts.filter(({ quantity }) => quantity > 0);
    const quantity = holding.reduce(
      (sum, account) => sum + account.quantity,
      0,
    );
    if (holding.length < accounts.length) {
      split = true;
    }

    return holding.map((account) => ({
      key: account.id,
      name: account.name,
      value: (value * account.quantity) / quantity,
    }));
  });

  return { items, split };
}

/**
 * A pie by investment, investment group or account. Its total is always that of the investments: split or
 * grouped values add up with other float errors, which can change the total as displayed.
 *
 * @param {Array} investments See toHoldings()
 * @param {'investment'|'group'|'account'} by
 * @returns {Object} See toSlices(), and split: see toAccountItems()
 */
export function toPie(investments, by) {
  const byInvestment = investments.map(({ id, name, value }) => ({
    key: id,
    name,
    value,
  }));
  let items = byInvestment;
  let split = false;

  if (by === 'group') {
    items = investments.map(({ group, value }) => ({
      key: group.id,
      name: group.name,
      value,
    }));
  } else if (by === 'account') {
    ({ items, split } = toAccountItems(investments));
  }

  return { ...toSlices(items), total: toSlices(byInvestment).total, split };
}

let request = null;

/**
 * Held investments, requested once per page for all portfolio widgets.
 *
 * @returns {Promise<Array>} See toHoldings()
 */
export function fetchHoldings() {
  if (request) {
    return request;
  }

  request = window.axios
    // An inactive investment can still be held
    .get(window.route('api.v1.investments.summary', { active: 'all' }))
    .then(({ data }) => toHoldings(data.data))
    .catch((error) => {
      // Not kept, so that a rebuilt widget tries again
      request = null;
      throw error;
    });

  return request;
}
