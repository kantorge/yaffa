<template>
  <!-- Phones: only the summary and Save stay on the screen, the rest is part of the page -->
  <div class="card mb-3 d-lg-none">
    <div class="card-body d-flex align-items-end gap-3">
      <div v-if="showCallback" class="flex-grow-1">
        <label class="form-label" :for="`${idPrefix}-callback-mobile`">
          {{ __('Action after saving') }}
        </label>
        <select
          :id="`${idPrefix}-callback-mobile`"
          v-model="selectedCallback"
          class="form-select"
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
      <button
        class="btn btn-secondary ms-auto"
        type="button"
        @click="$emit('cancel')"
      >
        {{ __('Cancel') }}
      </button>
    </div>
  </div>

  <div class="card mb-3 transaction-form-footer">
    <div class="card-body py-2 d-flex align-items-center gap-3 gap-xl-4">
      <div class="transaction-form-summary">
        <slot></slot>
      </div>
      <div
        v-if="showCallback"
        class="d-none d-lg-flex align-items-center gap-2 ms-auto"
      >
        <label
          class="d-none d-xl-block text-nowrap"
          :for="`${idPrefix}-callback`"
        >
          {{ __('Action after saving') }}
        </label>
        <select
          :id="`${idPrefix}-callback`"
          v-model="selectedCallback"
          class="form-select"
          dusk="action-after-save"
          :aria-label="__('Action after saving')"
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
      <div class="text-nowrap" :class="{ 'ms-auto': !showCallback }">
        <button
          class="btn btn-secondary d-none d-lg-inline-block me-2"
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
</template>

<script>
  import { __ } from '@/shared/lib/i18n';
  import { Button as SubmitButton } from 'vform/src/components/bootstrap5';

  // The bar at the end of the standard and investment forms. The default slot is the summary on its left.
  export default {
    components: { SubmitButton },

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
  }

  .transaction-form-summary {
    flex: 1 1 0;
    min-width: 0;
    max-width: 36rem;
  }

  /* A field reached with the keyboard must not end up behind the bar */
  form:has(> .transaction-form-footer)
    :is(input, select, button, a, .ts-control) {
    scroll-margin-bottom: 7rem;
  }
</style>
