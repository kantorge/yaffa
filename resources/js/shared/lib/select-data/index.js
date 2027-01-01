// One shared, in-page copy of the reference data the transaction forms need (accounts, payees, investments,
// categories, tags, currencies) plus recent usage. Loaded once and memoized; everything after that (ranking,
// search, currency lookup) is local. Plain module, no store: this app keeps no global state.
import { __ } from '@/shared/lib/i18n/translate';
import { categoryFullName, rankByUsage, searchEntities } from './ranking.js';

export * from './ranking.js';

let pending = null;

function build(reference, usage) {
  const categoriesById = new Map(reference.categories.map((c) => [c.id, c]));

  return {
    accounts: reference.accounts,
    payees: reference.payees,
    investments: reference.investments,
    tags: reference.tags,
    categories: reference.categories.map((c) => ({
      ...c,
      full_name: categoryFullName(c, categoriesById),
    })),
    currencies: new Map(reference.currencies.map((c) => [c.id, c])),
    usage,
  };
}

/** Resolves once the page has fully loaded (after the first render), so the preload never competes with rendering. */
function whenPageIdle() {
  return new Promise((resolve) => {
    const start = () => setTimeout(resolve, 0);

    if (document.readyState === 'complete') {
      start();
    } else {
      window.addEventListener('load', start, { once: true });
    }
  });
}

/**
 * Resolves with the shared data. The request starts only after the page has loaded. A failed load is not
 * remembered, so a retry refetches.
 */
export function loadSelectData() {
  if (pending === null) {
    pending = whenPageIdle()
      .then(() =>
        Promise.all([
          window.axios.get(window.route('api.v1.reference-data')),
          window.axios.get(window.route('api.v1.reference-data.usage')),
        ]),
      )
      .then(([reference, usage]) => build(reference.data, usage.data))
      .catch((error) => {
        pending = null;
        throw error;
      });
  }

  return pending;
}

/**
 * The "Most used", "Recent" and "Other" groups of a createLocalSelect() dropdown.
 *
 * @param {Array} candidates see rankByUsage()
 * @param {Map} usageMap from aggregateUsage()
 * @param {function(Object): Object} toItem maps a candidate to the select's `{ id, text, ... }`
 * @param {{ otherLabel?: string, total?: number }} [options] `total`: see rankByUsage()
 */
export function usageGroups(
  candidates,
  usageMap,
  toItem,
  { otherLabel = __('Other'), ...ranking } = {},
) {
  const { mostUsed, recent, fill } = rankByUsage(candidates, usageMap, ranking);

  return [
    { id: 'most-used', label: __('Most used'), items: mostUsed },
    { id: 'recent', label: __('Recent'), items: recent },
    { id: 'other', label: otherLabel, items: fill },
  ].map((group) => ({ ...group, items: group.items.map(toItem) }));
}

export const toAccountItem = ({ id, name, alias, matchedVia }) => ({
  id,
  text: name,
  alias,
  matchedVia,
});

/**
 * The `suggestions` and `search` options of a createLocalSelect() that picks one of the active accounts.
 *
 * @param {function(): ?Object} getData the loadSelectData() result, or null while it loads
 * @param {function(Object): Map} usageOf ranks the accounts, e.g. accountUsage
 * @param {Object} [options] passed on to usageGroups()
 */
export function activeAccountOptions(getData, usageOf, options) {
  const accounts = () => getData()?.accounts.filter((a) => a.active) ?? [];

  return {
    suggestions: () =>
      usageGroups(
        accounts(),
        getData() ? usageOf(getData().usage) : new Map(),
        toAccountItem,
        options,
      ),
    search: (term) =>
      searchEntities(accounts(), term).slice(0, 50).map(toAccountItem),
  };
}

/** Add or update a row in the loaded data (e.g. a payee just created or reactivated). `kind` is a data key. */
export async function upsertEntity(kind, row) {
  const data = await loadSelectData();
  const index = data[kind].findIndex((e) => e.id === row.id);

  if (index === -1) {
    data[kind].push(row);
  } else {
    data[kind][index] = { ...data[kind][index], ...row };
  }
}

/**
 * Ids of the categories whose items expect a tag (e.g. a claim number on a recharge).
 * Resolves with an empty set when the data cannot be loaded: the check is only a reminder.
 */
export async function loadTagRequiredCategoryIds() {
  try {
    const data = await loadSelectData();

    return new Set(
      data.categories
        .filter((c) => c.tag_requirement && c.tag_requirement !== 'none')
        .map((c) => c.id),
    );
  } catch {
    return new Set();
  }
}
