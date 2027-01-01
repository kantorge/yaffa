<template>
  <div
    id="transaction-form-footer"
    v-stuck
    class="card mb-3 transaction-form-footer"
    :class="{ 'transaction-form-footer-short': !showCallback }"
  >
    <div class="card-body py-2 transaction-form-footer-body">
      <div class="transaction-form-summary">
        <slot></slot>
      </div>
      <div class="transaction-form-controls">
        <div v-if="showCallback" class="transaction-form-callback">
          <label class="text-nowrap" :for="`${idPrefix}-callback`">
            {{ __('Action after saving') }}
          </label>
          <select
            :id="`${idPrefix}-callback`"
            v-model="selectedCallback"
            class="form-select"
            dusk="action-after-save"
          >
            <option
              v-for="item in callbackOptions"
              :key="item.value"
              :value="item.value"
            >
              {{ item.label }}
            </option>
          </select>
        </div>
        <div class="transaction-form-buttons text-nowrap">
          <button
            class="btn btn-secondary"
            type="button"
            @click="$emit('cancel')"
          >
            {{ __('Cancel') }}
          </button>
          <SubmitButton
            :id="`${idPrefix}-Save`"
            class="btn btn-primary"
            :disabled="form.busy"
            :form="form"
          >
            <span v-show="!form.busy" class="fa fa-save me-1"></span>
            {{ __('Save') }}
          </SubmitButton>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
  import { __ } from '@/shared/lib/i18n';
  import { Button as SubmitButton } from 'vform/src/components/bootstrap5';
  import { stuck } from '@/shared/lib/vue/stuckDirective';

  // The bar at the end of the standard and investment forms. The default slot is the summary on its left.
  export default {
    components: { SubmitButton },

    directives: { stuck },

    props: {
      idPrefix: { type: String, required: true },
      form: { type: Object, required: true },
      callback: { type: String, default: null },
      callbackOptions: { type: Array, default: () => [] },
      showCallback: { type: Boolean, default: true },
    },

    emits: ['cancel', 'update:callback'],

    computed: {
      selectedCallback: {
        get() {
          return this.callback;
        },
        set(value) {
          this.$emit('update:callback', value);
        },
      },
    },

    methods: { __ },
  };
</script>

<style>
  .transaction-form-footer {
    position: sticky;
    bottom: 0;
    /* Above the fields scrolling under it, below their open dropdowns */
    z-index: 10;
    /* Its layout depends on its own width: the menu and the dialogs change that, not only the screen */
    container-type: inline-size;
  }

  /*
   * Phones: only the checks stay on the screen. The action and the buttons below them follow at the end of the
   * form, or when one of them has the focus.
   */
  @media (max-width: 575.98px) {
    .transaction-form-footer:not(:focus-within) {
      bottom: -7.75rem;
    }

    .transaction-form-footer-short:not(:focus-within) {
      bottom: -3.5rem;
    }
  }

  /* Set apart from the fields only while they scroll under it */
  .transaction-form-footer[data-stuck] {
    background: var(--yaffa-stuck-footer-bg, var(--cui-tertiary-bg));
    box-shadow:
      0 -2px 0 var(--yaffa-stuck-header-bg, var(--cui-border-color)),
      0 -0.375rem 0.75rem rgba(0, 0, 0, 0.2);
  }

  /* Narrow: everything below each other */
  .transaction-form-footer-body,
  .transaction-form-summary,
  .transaction-form-controls {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
  }

  .transaction-form-check {
    min-width: 0;
  }

  .transaction-form-check + .transaction-form-check,
  .transaction-form-controls {
    padding-top: 0.5rem;
    border-top: 1px solid var(--cui-border-color);
  }

  .transaction-form-buttons {
    display: flex;
    gap: 0.5rem;
  }

  .transaction-form-buttons > .btn {
    flex: 1 1 0;
  }

  @container (max-width: 35.99rem) {
    .transaction-form-check-inline {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      column-gap: 1rem;
    }

    /* Nothing to tell yet */
    .transaction-form-check-idle {
      display: none;
    }
  }

  /* Medium: the checks next to each other, the action and the buttons in a row below them */
  @container (min-width: 36rem) {
    .transaction-form-summary {
      flex-direction: row;
      gap: 0;
    }

    .transaction-form-check + .transaction-form-check {
      flex-shrink: 0;
      margin-left: 1rem;
      padding: 0 0 0 1rem;
      border-top: 0;
      border-left: 1px solid var(--cui-border-color);
    }

    .transaction-form-controls {
      flex-direction: row;
      justify-content: flex-end;
      column-gap: 1rem;
    }

    .transaction-form-callback {
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }
  }

  /* Wide: everything in one row */
  @container (min-width: 56rem) {
    .transaction-form-footer-body {
      flex-direction: row;
      justify-content: space-between;
      gap: 1.5rem;
    }

    .transaction-form-summary {
      flex: 1 1 0;
      min-width: 0;
      max-width: 44rem;
    }

    .transaction-form-check + .transaction-form-check {
      padding-right: 1rem;
      border-right: 1px solid var(--cui-border-color);
    }

    .transaction-form-controls {
      align-self: center;
      padding-top: 0;
      border-top: 0;
    }

    .transaction-form-callback {
      display: block;
    }

    .transaction-form-buttons > .btn {
      min-width: 6rem;
      min-height: 3.25rem;
    }
  }

  /* A field reached with the keyboard must not end up behind the bar */
  form:has(> .transaction-form-footer)
    :is(input, select, button, a, .ts-control) {
    scroll-margin-bottom: 7rem;
  }
</style>
