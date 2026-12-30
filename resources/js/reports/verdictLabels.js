// The verdict labels an account carries in the cash plan, in the order of the filter.
// The badges and the filter both use these, so they can't disagree.
export const VERDICT_LABELS = [
  'gap',
  'over_limit',
  'below_buffer',
  'within_band',
  'within_limit',
  'safe_to_invest',
  'provisional',
  'not_reviewed',
];

export function verdictLabels({ plan, verdict }) {
  if (!plan.included) {
    return ['not_reviewed'];
  }
  if (!verdict) {
    return [];
  }

  let label = verdict.type;
  if (label === 'gap' && plan.credit_line) {
    label = 'over_limit';
  } else if (label === 'gap' && !verdict.below_zero_month) {
    label = 'below_buffer';
  }

  return verdict.provisional ? [label, 'provisional'] : [label];
}

// 'reviewed' stands for every account with a review, whatever its verdict. It is the default.
export function matchesVerdictFilter(account, selected) {
  const labels = verdictLabels(account);
  return (
    labels.some((label) => selected.includes(label)) ||
    (selected.includes('reviewed') && !labels.includes('not_reviewed'))
  );
}

// 'reviewed' and the single verdicts replace each other; 'not_reviewed' combines with both.
export function toggleVerdictFilter(selected, key) {
  let next;
  if (selected.includes(key)) {
    next = selected.filter((k) => k !== key);
  } else if (key === 'reviewed') {
    next = [...selected.filter((k) => k === 'not_reviewed'), key];
  } else if (key === 'not_reviewed') {
    next = [...selected, key];
  } else {
    next = [...selected.filter((k) => k !== 'reviewed'), key];
  }
  return next.length ? next : ['reviewed'];
}
