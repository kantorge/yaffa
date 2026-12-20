<template>
  <widget-card
    :id="`widget${widgetName}`"
    :title="title"
    :state="state"
    :message="message"
  >
    <template #empty-action>
      <a
        v-if="baseCurrency"
        :href="route('investments.index')"
        class="btn btn-sm btn-outline-primary"
      >
        {{ __('Manage investments') }}
      </a>
      <a
        v-else
        :href="route('currencies.index')"
        class="btn btn-sm btn-outline-primary"
      >
        {{ __('widget.card.manageCurrencies') }}
      </a>
    </template>

    <ul class="list-group list-group-flush">
      <li class="list-group-item d-flex justify-content-between fw-bold">
        <span>
          {{ __('widget.accountBalance.total') }}
          <info-popover
            v-if="pie.incomplete"
            icon="fa-triangle-exclamation text-warning"
            :subject="title"
            :content="__('widget.portfolioBreakdown.missingValues')"
          ></info-popover>
          <info-popover
            v-if="split"
            icon="fa-triangle-exclamation text-warning"
            :subject="title"
            :content="__('widget.portfolioByAccount.split')"
          ></info-popover>
        </span>
        <span class="text-nowrap">
          {{ toFormattedCurrency(pie.total, locale, baseCurrency) }}
        </span>
      </li>
    </ul>
    <div class="card-body">
      <portfolio-pie-chart
        :slices="pie.slices"
        :label="title"
      ></portfolio-pie-chart>
    </div>
  </widget-card>
</template>

<script>
  import { __, toFormattedCurrency } from '@/shared/lib/i18n';
  import { loadAmCharts } from '@/shared/lib/charts/loadAmCharts';
  import InfoPopover from '@/shared/ui/InfoPopover.vue';
  import WidgetCard from '@/shared/ui/WidgetCard.vue';
  import { fetchHoldings, toAccountItems, toSlices } from '../../portfolio';
  import PortfolioPieChart from '../PortfolioPieChart.vue';

  const WIDGETS = {
    investment: {
      name: 'InvestmentPortfolioChart',
      title: () => __('widget.investmentPortfolioChart.cardTitle'),
    },
    group: {
      name: 'PortfolioByGroup',
      title: () => __('widget.portfolioByGroup.cardTitle'),
    },
    account: {
      name: 'PortfolioByAccount',
      title: () => __('widget.portfolioByAccount.cardTitle'),
    },
  };

  /**
   * The total of the portfolio, and a pie chart of its value by investment, investment group or account.
   */
  export default {
    name: 'PortfolioBreakdown',

    components: {
      InfoPopover,
      PortfolioPieChart,
      WidgetCard,
    },

    props: {
      by: {
        type: String,
        required: true,
        validator: (value) => Object.hasOwn(WIDGETS, value),
      },
    },

    data() {
      return {
        baseCurrency: window.YAFFA.userSettings.baseCurrency,
        locale: window.YAFFA.userSettings.locale,
        pie: { slices: [], total: 0, incomplete: false },
        // Whether a negative quantity on an account was split, see toAccountItems()
        split: false,
        // State of WidgetCard
        state: 'loading',
        message: null,
      };
    },

    computed: {
      widgetName() {
        return WIDGETS[this.by].name;
      },

      title() {
        return WIDGETS[this.by].title();
      },
    },

    async created() {
      // Verify if base currency is set. Without this, there is nothing to calculate.
      if (!this.baseCurrency) {
        this.message = __('widget.card.noBaseCurrency');
        this.state = 'empty';
        return;
      }

      let investments;
      try {
        // Stay in the loading state until the chart can be drawn
        [investments] = await Promise.all([fetchHoldings(), loadAmCharts()]);
      } catch {
        this.state = 'error';
        return;
      }

      this.pie = toSlices(this.items(investments));

      if (!investments.length) {
        this.message = __('widget.investmentPortfolio.empty');
      } else if (!this.pie.slices.length) {
        this.message = __('widget.portfolioBreakdown.noValues');
      }
      this.state = this.message ? 'empty' : 'ready';
    },

    methods: {
      // Items of toSlices()
      items(investments) {
        if (this.by === 'account') {
          const { items, split } = toAccountItems(investments);
          this.split = split;

          return items;
        }

        return investments.map(({ id, name, group, value }) =>
          this.by === 'group'
            ? { key: group.id, name: group.name, value }
            : { key: id, name, value },
        );
      },

      toFormattedCurrency,
      __,
    },
  };
</script>
