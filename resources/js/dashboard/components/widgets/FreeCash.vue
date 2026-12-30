<template>
  <widget-card
    id="widgetFreeCash"
    :title="__('widget.freeCash.cardTitle')"
    :state="state"
    :message="message"
  >
    <template v-if="!baseCurrency" #empty-action>
      <a
        :href="route('currencies.index')"
        class="btn btn-sm btn-outline-primary"
      >
        {{ __('widget.card.manageCurrencies') }}
      </a>
    </template>

    <ul class="list-group list-group-flush">
      <li class="list-group-item d-flex justify-content-between fw-bold">
        <span>{{ __('widget.accountBalance.total') }}</span>
        <span>{{ toFormattedCurrency(total, locale, baseCurrency) }}</span>
      </li>
      <a
        v-for="account in accounts"
        :key="account.id"
        :href="route('account-entity.show', { account_entity: account.id })"
        class="list-group-item list-group-item-action d-flex justify-content-between"
        :data-account="account.id"
      >
        <span class="pe-2">{{ account.name }}</span>
        <span class="text-end">
          <span v-if="Object.hasOwn(account, 'cash_foreign')">
            {{
              toFormattedCurrency(
                account.cash_foreign,
                locale,
                account.currency,
              )
            }}
            /
          </span>
          {{ toFormattedCurrency(account.cash, locale, baseCurrency) }}
        </span>
      </a>
    </ul>
  </widget-card>
</template>

<script>
  import {
    __,
    getCurrencyDecimals,
    toFormattedCurrency,
  } from '@/shared/lib/i18n';
  import { pollUntilReady } from '@/shared/lib/busyPoll';
  import WidgetCard from '@/shared/ui/WidgetCard.vue';

  export default {
    name: 'FreeCash',

    components: {
      WidgetCard,
    },

    data() {
      return {
        baseCurrency: window.YAFFA.userSettings.baseCurrency,
        locale: window.YAFFA.userSettings.locale,
        // Active accounts that hold investments and have free cash
        accounts: [],
        // State of WidgetCard
        state: 'loading',
        message: null,
        cancelPoll: null,
      };
    },

    computed: {
      total() {
        return this.accounts.reduce((sum, { cash }) => sum + cash, 0);
      },
    },

    created() {
      // Verify if base currency is set. Without this, there is nothing to calculate.
      if (!this.baseCurrency) {
        this.message = __('widget.card.noBaseCurrency');
        this.state = 'empty';
        return;
      }

      this.cancelPoll = pollUntilReady(
        () =>
          axios
            .get(this.route('api.v1.accounts.balance'))
            .then((response) => response.data),
        {
          onBusy: (message) => {
            this.message = message;
          },
          onReady: ({ accountBalanceData }) => {
            this.accounts = accountBalanceData.filter(
              (account) =>
                account.active &&
                account.investments !== 0 &&
                this.hasFreeCash(account),
            );
            this.message = this.accounts.length
              ? null
              : __('widget.freeCash.empty');
            this.state = this.accounts.length ? 'ready' : 'empty';
          },
          onError: () => {
            this.message = null;
            this.state = 'error';
          },
        },
      );
    },

    beforeUnmount() {
      // Cancel any pending retry when the component is destroyed
      this.cancelPoll?.();
    },

    methods: {
      // Whether the cash is above zero as displayed, i.e. rounded in the currency of the account
      hasFreeCash({ cash, cash_foreign: cashForeign, currency }) {
        const decimals = getCurrencyDecimals(currency, this.locale);

        return Number((cashForeign ?? cash).toFixed(decimals)) > 0;
      },

      toFormattedCurrency,
      __,
    },
  };
</script>
