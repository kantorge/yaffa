<template>
  <div class="form-check">
    <input
      :id="id"
      v-model="checked"
      class="form-check-input"
      type="checkbox"
      :aria-describedby="`${id}-hint`"
    />
    <label class="form-check-label" :for="id">
      {{ __('Skip to nearest future occurrence') }}
    </label>
    <div :id="`${id}-hint`" class="form-text">
      {{ __('Also skips any other occurrences that are still due.') }}
      <span v-if="mayClose" class="d-block text-warning">
        <i class="fa fa-triangle-exclamation" aria-hidden="true"></i>
        {{ __('May close this schedule if no occurrences remain.') }}
      </span>
    </div>
  </div>
</template>

<script>
  import { __ } from '@/shared/lib/i18n';

  export default {
    name: 'CatchUpScheduleOption',
    props: {
      id: { type: String, required: true },
      modelValue: { type: Boolean, default: false },
      // No occurrence would remain after catching up
      mayClose: { type: Boolean, default: false },
    },
    emits: ['update:modelValue'],
    computed: {
      checked: {
        get() {
          return this.modelValue;
        },
        set(value) {
          this.$emit('update:modelValue', value);
        },
      },
    },
    methods: { __ },
  };
</script>
