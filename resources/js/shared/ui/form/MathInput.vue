<template>
  <input
    :value="modelValue"
    type="text"
    inputmode="decimal"
    @blur.stop="updateAmount($event.target)"
    @keydown.enter="onEnter"
    @paste.stop="updateAmount($event.target)"
  />
</template>

<script>
  import { evaluateAmount } from './evaluateAmount';
  import { __ } from '@/shared/lib/i18n';
  import * as toastHelpers from '@/shared/lib/toast';

  export default {
    name: 'MathInput',
    props: {
      modelValue: [Number, String],
    },
    emits: ['update:modelValue'],
    methods: {
      updateAmount: function (target) {
        let amount;
        let valid = true;
        try {
          // Make some preparations to the input value
          let input = target.value;

          // Replace commas with dots if locale has comma as decimal separator
          if (
            this.getDecimalSeparator(window.YAFFA.userSettings.locale) === ','
          ) {
            input = input.replace(/,/g, '.');
          } else {
            // Otherwise, remove commas, assuming they are thousands separators
            input = input.replace(/,/g, '');
          }

          // Remove any spaces
          input = input.replace(/\s/g, '');

          // Evaluate the input (null if empty), without float-representation noise
          const result = evaluateAmount(input);
          amount = result.amount;

          // Only genuinely over-precise input (more decimals than the
          // cleanup ceiling) is rounded - warn, since this is the one
          // case where the emitted value differs from what was typed.
          if (result.rounded) {
            toastHelpers.showWarningToast(
              __(
                'The entered value had more decimal places than supported and was rounded.',
              ),
            );
          }

          // Write the value now rather than waiting for Vue's async re-render,
          // so a native form submit triggered right after (Enter) sends it.
          if (target.value !== String(amount ?? '')) {
            target.value = amount ?? '';
          }
        } catch (_error) {
          valid = false;
          // On error, leave the input value and the amount as is
          amount = this.modelValue;

          // Display a toast message
          toastHelpers.showErrorToast(
            __('Error while evaluating the input as a mathematical expression'),
          );
        }

        this.$emit('update:modelValue', amount);
        return valid;
      },

      onEnter(event) {
        // Enter confirming an IME candidate is not a submit attempt
        if (event.isComposing || event.keyCode === 229) {
          return;
        }

        // Do not submit a form with an expression that cannot be evaluated
        if (!this.updateAmount(event.target)) {
          event.preventDefault();
        }
      },

      getDecimalSeparator(locale) {
        const numberWithDecimalSeparator = 1.1;
        return Intl.NumberFormat(locale)
          .formatToParts(numberWithDecimalSeparator)
          .find((part) => part.type === 'decimal').value;
      },

      __,
    },
  };
</script>
