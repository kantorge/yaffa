<template>
  <widget-card
    id="widgetInvestmentPortfolio"
    :title="__('widget.investmentPortfolio.cardTitle')"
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
      <li class="list-group-item d-flex align-items-baseline gap-2 fw-bold">
        <span class="me-auto">
          {{ __('widget.accountBalance.total') }}
          <info-popover
            v-if="pie.incomplete"
            icon="fa-triangle-exclamation text-warning"
            :subject="__('widget.investmentPortfolio.cardTitle')"
            :content="__('widget.portfolioBreakdown.missingValues')"
          ></info-popover>
        </span>
        <span class="text-nowrap">
          {{ toFormattedCurrency(pie.total, locale, baseCurrency) }}
        </span>
        <span
          class="portfolio-share text-muted fw-normal"
          :title="__('widget.investmentPortfolio.share')"
        >
          <i class="fa fa-chart-pie" aria-hidden="true"></i>
          <span class="visually-hidden">
            {{ __('widget.investmentPortfolio.share') }}
          </span>
        </span>
      </li>
      <li
        v-for="investment in investments"
        :key="investment.id"
        class="list-group-item list-group-item-action d-flex align-items-baseline gap-2"
        :data-investment="investment.id"
      >
        <!-- The whole row is the link, except the help button -->
        <a
          :href="route('investments.show', { investment: investment.id })"
          class="me-auto text-decoration-none text-reset stretched-link"
        >
          {{ investment.name }}
        </a>
        <span v-if="investment.value === null" class="text-muted text-end">
          {{
            investment.price === null
              ? __('widget.investmentPortfolio.noPrice')
              : __('widget.investmentPortfolio.noRate')
          }}
        </span>
        <span
          v-else
          class="text-nowrap"
          :class="{ 'text-danger': investment.value < 0 }"
        >
          {{ toFormattedCurrency(investment.value, locale, baseCurrency) }}
        </span>
        <small class="portfolio-share text-muted">
          <info-popover
            v-if="isLeftOut(investment.value)"
            class="position-relative z-2"
            icon="fa-triangle-exclamation text-warning"
            :subject="investment.name"
            :content="leftOutReason(investment)"
          ></info-popover>
          <template v-else-if="counts(investment.value)">
            {{ formatShare(investment.value / pie.total, locale) }}
          </template>
        </small>
      </li>
    </ul>
  </widget-card>
</template>

<script>
  import { __, toFormattedCurrency } from '@/shared/lib/i18n';
  import InfoPopover from '@/shared/ui/InfoPopover.vue';
  import WidgetCard from '@/shared/ui/WidgetCard.vue';
  import {
    counts,
    fetchHoldings,
    formatShare,
    isLeftOut,
    toPie,
  } from '../../portfolio';

  /**
   * The held investments with their value and share. One that cannot be part of the total says why.
   */
  export default {
    name: 'InvestmentPortfolio',

    components: {
      InfoPopover,
      WidgetCard,
    },

    data() {
      return {
        baseCurrency: window.YAFFA.userSettings.baseCurrency,
        locale: window.YAFFA.userSettings.locale,
        // See toHoldings()
        investments: [],
        // State of WidgetCard
        state: 'loading',
        message: null,
      };
    },

    computed: {
      // Gives the total of the values that count
      pie() {
        return toPie(this.investments, 'investment');
      },
    },

    async created() {
      // Verify if base currency is set. Without this, there is nothing to calculate.
      if (!this.baseCurrency) {
        this.message = __('widget.card.noBaseCurrency');
        this.state = 'empty';
        return;
      }

      try {
        this.investments = await fetchHoldings();
      } catch {
        this.state = 'error';
        return;
      }

      if (!this.investments.length) {
        this.message = __('widget.investmentPortfolio.empty');
      }
      this.state = this.investments.length ? 'ready' : 'empty';
    },

    methods: {
      leftOutReason({ value, price }) {
        if (value !== null) {
          return __('widget.investmentPortfolio.negativeInfo');
        }

        return price === null
          ? __('widget.investmentPortfolio.noPriceInfo')
          : __('widget.investmentPortfolio.noRateInfo');
      },

      counts,
      formatShare,
      isLeftOut,
      toFormattedCurrency,
      __,
    },
  };
</script>

<style scoped>
  /* Its own column, so that the values line up with the total */
  .portfolio-share {
    flex: 0 0 3.25rem;
    text-align: end;
  }
</style>
