import { createApp, h, ref } from 'vue';
import MathInput from '@/shared/ui/form/MathInput.vue';
import { warnOnCurrencyChange } from '@/shared/lib/ui/currencyChangeWarning';
import { __, toFormattedCurrency } from '@/shared/lib/i18n';

const currencySelect = document.getElementById('currency_id');
if (currencySelect) {
  warnOnCurrencyChange(
    currencySelect,
    __(
      'Changing the currency does not convert or recalculate any existing transactions on this account - they keep their current numeric value, now interpreted in the new currency.',
    ),
  );
}

// The stored cash plan band, read-only; a credit line's band [-limit, 0] is shown as its limit
const cashBandEl = document.getElementById('cash-band');
if (cashBandEl?.dataset.min !== undefined) {
  const { min, max, creditLine, currency } = cashBandEl.dataset;
  const money = (value) =>
    toFormattedCurrency(
      value,
      window.YAFFA.userSettings.locale,
      JSON.parse(currency),
    );
  document.getElementById('cash-band-text').textContent =
    creditLine === '1'
      ? __('Credit limit :limit', { limit: money(-Number(min)) })
      : `${__('Band')}: ${money(min)} – ${money(max)}`;
}

// MathInput accepts locale decimal separators and simple math expressions;
// it submits with the native form through the plain `name` attribute.
const openingBalanceEl = document.getElementById('opening-balance');
if (openingBalanceEl) {
  const value = ref(openingBalanceEl.dataset.value);
  createApp({
    render: () =>
      h(MathInput, {
        id: 'opening_balance',
        class: 'form-control',
        name: 'config[opening_balance]',
        modelValue: value.value,
        'onUpdate:modelValue': (v) => (value.value = v),
      }),
  }).mount(openingBalanceEl);
}
