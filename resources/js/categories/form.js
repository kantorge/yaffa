// A parent with budget suggestions off excludes this category: lock the checkbox while it is selected
const parentSelect = document.getElementById('parent_id');
const suggestionsCheckbox = document.getElementById(
  'calculate_budget_suggestions',
);
const suggestionsHidden = document.getElementById(
  'calculate_budget_suggestions_hidden',
);
const suggestionsStatus = document.getElementById(
  'calculate_budget_suggestions_status',
);

parentSelect.addEventListener('change', () => {
  const excluded =
    parentSelect.selectedOptions[0]?.dataset.suggestionsOff === '1';
  suggestionsCheckbox.disabled = excluded;
  // A disabled checkbox is not submitted: the hidden input carries its current state instead
  suggestionsHidden.value = excluded && suggestionsCheckbox.checked ? 1 : 0;
  suggestionsStatus.hidden = !excluded;
  // A hidden element still describes a field that references it
  if (excluded) {
    suggestionsCheckbox.setAttribute(
      'aria-describedby',
      'calculate_budget_suggestions_status',
    );
  } else {
    suggestionsCheckbox.removeAttribute('aria-describedby');
  }
});
