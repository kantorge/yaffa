<template>
  <widget-card
    id="widgetCategoryWaterfall"
    :title="__('widget.categoryWaterfall.cardTitle')"
    :state="state"
    :message="emptyMessage"
    :min-body-height="382"
  >
    <template v-if="!baseCurrency" #empty-action>
      <a
        :href="route('currencies.index')"
        class="btn btn-sm btn-outline-primary"
      >
        {{ __('widget.card.manageCurrencies') }}
      </a>
    </template>

    <template v-if="baseCurrency" #toolbar>
      <div
        class="waterfall-toolbar d-flex justify-content-between align-items-center"
      >
        <button
          class="btn"
          type="button"
          :aria-label="__('widget.categoryWaterfall.previousMonthTitle')"
          :title="__('widget.categoryWaterfall.previousMonthTitle')"
          @click="previousMonth"
        >
          <i class="fa fa-chevron-left"></i>
        </button>
        <div class="waterfall-toolbar-title" aria-live="polite">
          {{ dateLabel }}
          <info-popover
            v-if="missingRateCurrencies.length > 0"
            icon="fa-triangle-exclamation text-warning"
            :subject="__('widget.categoryWaterfall.cardTitle')"
            :content="missingRatesTooltip"
          ></info-popover>
        </div>
        <button
          class="btn"
          type="button"
          :aria-label="__('widget.categoryWaterfall.nextMonthTitle')"
          :title="__('widget.categoryWaterfall.nextMonthTitle')"
          @click="nextMonth"
        >
          <i class="fa fa-chevron-right"></i>
        </button>
      </div>
    </template>

    <div
      class="card-body"
      :class="{ 'opacity-50 pe-none': refreshing }"
      :aria-busy="refreshing"
    >
      <waterfall-chart
        :raw-data="rawData"
        :result-label="__('widget.categoryWaterfall.result')"
        :base-currency="baseCurrency"
        :locale="locale"
        :language="language"
        clickable
        @column-click="handleColumnClick"
      ></waterfall-chart>
    </div>

    <template v-if="baseCurrency" #footer>
      <div class="text-end">
        <waterfall-group-toggles
          v-model="include"
          @update:model-value="refreshData"
        ></waterfall-group-toggles>
      </div>
    </template>
  </widget-card>
</template>

<script>
  import InfoPopover from '@/shared/ui/InfoPopover.vue';
  import { __, toFormattedDate } from '@/shared/lib/i18n';
  import { toIsoDateString } from '@/shared/lib/helpers';
  import { loadAmCharts } from '@/shared/lib/charts/loadAmCharts';
  import WidgetCard from '@/shared/ui/WidgetCard.vue';
  import WaterfallChart from '@/shared/ui/charts/WaterfallChart.vue';
  import WaterfallGroupToggles from '@/shared/ui/charts/WaterfallGroupToggles.vue';

  export default {
    components: {
      InfoPopover,
      WidgetCard,
      'waterfall-chart': WaterfallChart,
      'waterfall-group-toggles': WaterfallGroupToggles,
    },
    props: {
      categoryAxisVisible: {
        type: Boolean,
        default: false,
      },
      // Initially selected waterfall groups: 'standard', 'income', 'trades'
      initialInclude: {
        type: Array,
        default: () => ['standard', 'income', 'trades'],
      },
    },
    data() {
      return {
        // State of WidgetCard
        state: 'loading',
        refreshing: false,
        latestRequestId: 0,
        baseCurrency: window.YAFFA.userSettings.baseCurrency,
        locale: window.YAFFA.userSettings.locale,
        language: window.YAFFA.userSettings.language,
        rawData: [],
        missingRateCurrencies: [],
        year: new Date().getFullYear(),
        month: new Date().getMonth() + 1,
        include: [...this.initialInclude],
      };
    },
    computed: {
      emptyMessage() {
        if (this.state !== 'empty') {
          return null;
        }

        return this.baseCurrency
          ? __('widget.categoryWaterfall.noDataInMonth')
          : __('widget.card.noBaseCurrency');
      },

      missingRatesTooltip() {
        const currencyList = this.missingRateCurrencies
          .map((currency) => `${currency.name} (${currency.iso_code})`)
          .join(', ');

        return (
          __('widget.categoryWaterfall.missingRatesTooltipPrefix') +
          currencyList +
          '. ' +
          __('widget.categoryWaterfall.missingRatesTooltipSuffix')
        );
      },

      dateLabel() {
        const date = new Date(this.year, this.month - 1, 1);
        return toFormattedDate(date, this.language, '', false, {
          year: 'numeric',
          month: 'long',
        });
      },
    },
    created() {
      // Verify if base currency is set. Without this, there is nothing to calculate.
      if (!this.baseCurrency) {
        this.state = 'empty';
        return;
      }

      // Start the download in parallel with the data request.
      // A failure is ignored here: refreshData() tries again when there is data to draw.
      loadAmCharts().catch(() => {});
      this.refreshData();
    },
    methods: {
      previousMonth: function () {
        this.month--;
        if (this.month < 1) {
          this.year--;
          this.month = 12;
        }

        this.refreshData();
      },

      nextMonth: function () {
        this.month++;
        if (this.month > 12) {
          this.year++;
          this.month = 1;
        }

        this.refreshData();
      },

      refreshData() {
        // Keep a chart that is already shown in place until the new data arrives
        if (this.state !== 'ready') {
          this.state = 'loading';
        }
        this.refreshing = true;

        // Only the latest request counts, as the user can switch months faster than data arrives
        const requestId = ++this.latestRequestId;

        // The path's transaction type is legacy and ignored when `include` is given
        const query = this.include
          .map((group) => `include[]=${encodeURIComponent(group)}`)
          .join('&');

        axios
          .get(
            `/api/v1/reports/waterfall/all/result/${this.year}/${this.month}?${query}`,
          )
          .then(async ({ data }) => {
            // Stay in the loading state until the chart can be drawn; a failed download is an error
            if (data.chartData.length) {
              await loadAmCharts();
            }

            if (requestId !== this.latestRequestId) {
              return;
            }

            this.rawData = data.chartData;
            this.missingRateCurrencies =
              data.warnings?.currenciesWithoutRates || [];
            this.state = this.rawData.length ? 'ready' : 'empty';
          })
          .catch(() => {
            if (requestId === this.latestRequestId) {
              this.state = 'error';
            }
          })
          .finally(() => {
            if (requestId === this.latestRequestId) {
              this.refreshing = false;
            }
          });
      },

      /**
       * Open the find transactions report, filtered to the month currently shown by
       * the chart, the transaction types that contributed to the clicked bucket, and
       * (for standard categories) the underlying top-level category. The find
       * transactions report already expands a top-level category into itself plus its
       * children (same as the budget chart and scheduled items filters), which matches
       * how this bucket was aggregated in the first place.
       */
      handleColumnClick(bucket) {
        const query = {
          date_from: toIsoDateString(new Date(this.year, this.month - 1, 1)),
          date_to: toIsoDateString(new Date(this.year, this.month, 0)),
          types: bucket.transaction_types || [],
        };

        if (bucket.category_id) {
          query.categories = [bucket.category_id];
        }

        window.location.href = this.route('reports.transactions', query);
      },

      __,
    },
  };
</script>

<style scoped>
  /* Same look as the toolbar of the schedule calendar widget (see .custom-calendar) */
  .waterfall-toolbar {
    padding: var(--cui-card-spacer-y) var(--cui-card-spacer-x) 0;
  }

  .waterfall-toolbar .btn {
    min-width: 41px;
    --cui-btn-border-radius: 0.25em;
    --cui-btn-border-color: var(--cui-border-color);
    --cui-btn-color: var(--cui-body-color);
    --cui-btn-hover-color: var(--cui-body-color);
    --cui-btn-hover-bg: var(--cui-tertiary-bg);
    --cui-btn-hover-border-color: var(--cui-border-color);
    --cui-btn-active-color: var(--cui-body-color);
    --cui-btn-active-bg: var(--cui-secondary-bg);
    --cui-btn-active-border-color: var(--cui-border-color);
  }

  .waterfall-toolbar-title {
    font-size: 1.1rem;
    font-weight: 500;
  }
</style>
