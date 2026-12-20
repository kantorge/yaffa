<template>
  <!-- Rows of a flush list group, as in a sidebar card -->
  <template v-if="adjustment">
    <li
      class="list-group-item d-flex justify-content-between align-items-center"
    >
      <span>
        <label for="inflationAdjustedSwitch">{{ __('Apply inflation') }}</label>
        <info-popover :content="description"></info-popover>
      </span>
      <div class="form-check mb-0">
        <input
          id="inflationAdjustedSwitch"
          :checked="modelValue"
          class="btn-check"
          type="checkbox"
          role="switch"
          @change="onChange"
        />
        <label
          class="btn btn-sm btn-outline-primary"
          for="inflationAdjustedSwitch"
        >
          <i class="fa fa-fw fa-check"></i>
        </label>
      </div>
    </li>
    <li
      v-if="showWarning"
      id="inflationMissingYears"
      class="list-group-item d-flex justify-content-between align-items-center"
      role="status"
    >
      <span>
        {{ __('Not all years have an inflation rate set') }}
        <i class="fa fa-exclamation-triangle text-warning me-1"></i>
      </span>
      <a
        :href="ratesUrl"
        target="_blank"
        rel="noopener"
        :title="__('Historical inflation rates')"
        :aria-label="__('Historical inflation rates')"
        class="btn btn-outline-secondary btn-sm"
      >
        <i class="fa fa-fw fa-external-link"></i>
      </a>
    </li>
  </template>
</template>

<script>
  import { __ } from '@/shared/lib/i18n';
  import {
    getInflationAdjustment,
    saveInflationAdjusted,
    uncoveredYears,
  } from '@/shared/lib/inflation';
  import InfoPopover from '@/shared/ui/InfoPopover.vue';

  // Switches a report between raw and inflation-adjusted amounts, and remembers the choice for
  // all reports. Not displayed until the user has inflation rates.
  export default {
    name: 'InflationSwitch',
    components: { InfoPopover },
    props: {
      modelValue: { type: Boolean, required: true },
      // First year of the displayed data, to warn about its missing rates
      earliestYear: { type: Number, default: null },
    },
    emits: ['update:modelValue'],
    data() {
      return {
        adjustment: getInflationAdjustment(),
        ratesUrl: route('inflation-rates.index'),
      };
    },
    computed: {
      showWarning() {
        return (
          this.modelValue &&
          uncoveredYears(this.earliestYear, this.adjustment).length > 0
        );
      },
      description() {
        return __(
          'Converts past amounts to the prices of :year, using your yearly inflation rates. Later amounts, transaction lists and detail tables are not changed.',
          { year: this.adjustment.reference_year },
        );
      },
    },
    methods: {
      onChange(event) {
        saveInflationAdjusted(event.target.checked);
        this.$emit('update:modelValue', event.target.checked);
      },
      __,
    },
  };
</script>
