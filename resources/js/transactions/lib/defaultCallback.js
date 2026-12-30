// URL parameters with which other pages prefill a new transaction. The plain menu links have none of them.
const CONTEXT_PARAMS = [
  'account',
  'account_from',
  'account_to',
  'investment',
  'schedule',
];

// Pages that are not worth returning to: the transaction forms themselves and the login
const NOT_AN_ORIGIN =
  /\/(login|transactions\/(create|create-from-draft|\d+\/(clone|edit|enter|finalize|replace|template)))(\/|$)/;

/**
 * The preselected "Action after saving".
 * - The link that opened the form can set it (?callback=...).
 * - Started from the menu: another new transaction.
 * - Started from a page (its account, payee, schedule, list...): back to that page.
 */
export function defaultCallback({ action, search, referrer, origin }) {
  const params = new URLSearchParams(search);
  if (params.get('callback')) {
    return params.get('callback');
  }

  if (action === 'create' && !CONTEXT_PARAMS.some((name) => params.get(name))) {
    return 'create';
  }

  const cameFrom = referrer ? new URL(referrer) : null;
  if (cameFrom?.origin === origin && !NOT_AN_ORIGIN.test(cameFrom.pathname)) {
    return 'back';
  }

  return ['edit', 'replace'].includes(action) ? 'show' : 'create';
}
