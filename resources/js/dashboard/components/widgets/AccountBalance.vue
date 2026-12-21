<template>
  <widget-card
    id="widgetAccountBalance"
    :title="__('widget.accountBalance.cardTitle')"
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

    <ul id="accordionAccountBalance" class="list-group list-group-flush">
      <li class="list-group-item d-flex justify-content-between fw-bold">
        <span>{{ __('widget.accountBalance.total') }}</span>
        <span :class="{ 'text-danger': totalValue < 0 }">
          {{ toFormattedCurrency(totalValue, locale, baseCurrency) }}
        </span>
      </li>
      <li
        v-for="(accountGroup, accountGroupId) in accountBalanceDataByGroups"
        :key="accountGroupId"
        class="list-group-item"
      >
        <div class="d-flex justify-content-between">
          <span
            data-coreui-toggle="collapse"
            data-parent="#accordionAccountBalance"
            :data-coreui-target="'#collapse_' + accountGroupId"
            :aria-controls="'#collapse_' + accountGroupId"
            class="collapse-control collapsed"
            aria-expanded="false"
            role="button"
          >
            <i class="fa fa-angle-down"></i>
            {{ accountGroup.name }}
          </span>
          <span :class="{ 'text-danger': accountGroup.sum < 0 }">
            {{ toFormattedCurrency(accountGroup.sum, locale, baseCurrency) }}
          </span>
        </div>
        <div
          :id="'collapse_' + accountGroupId"
          class="list-group collapse mt-3"
          aria-expanded="false"
        >
          <a
            v-for="(account, index) in accountGroup.accounts"
            :key="index"
            class="list-group-item d-flex justify-content-between list-group-item-action"
            :href="getRoute(account)"
          >
            <span>
              {{ account.name }}
            </span>
            <span :class="{ 'text-danger': account.sum < 0 }">
              <span v-if="account.hasOwnProperty('sum_foreign')">
                {{
                  toFormattedCurrency(
                    account.sum_foreign,
                    locale,
                    account.currency,
                  )
                }}
                /
              </span>
              {{ toFormattedCurrency(account.sum, locale, baseCurrency) }}
            </span>
          </a>
        </div>
      </li>
    </ul>

    <template v-if="state === 'ready'" #footer>
      <div class="text-end">
        <span
          v-if="withClosed"
          v-html="__('widget.accountBalance.closedIncluded')"
        ></span>
        <span
          v-if="!withClosed"
          v-html="__('widget.accountBalance.closedHidden')"
        ></span>

        <button
          class="btn btn-sm btn-ghost-dark ms-1"
          type="button"
          @click="toggleWithInactive"
        >
          {{
            withClosed
              ? __('widget.accountBalance.hideButton')
              : __('widget.accountBalance.showButton')
          }}
        </button>
      </div>
    </template>
  </widget-card>
</template>

<script>
  import { __, toFormattedCurrency } from '@/shared/lib/i18n';
  import { pollUntilReady } from '@/shared/lib/busyPoll';
  import WidgetCard from '@/shared/ui/WidgetCard.vue';

  export default {
    components: {
      WidgetCard,
    },

    props: {
      locale: {
        type: String,
        default: window.YAFFA.userSettings.locale,
      },
    },

    data() {
      return {
        baseCurrency: window.YAFFA.userSettings.baseCurrency,
        accountBalanceData: [],
        withClosed: false,
        // State of WidgetCard
        state: 'loading',
        message: null,
        cancelPoll: null,
      };
    },

    computed: {
      accountBalanceDataByGroups() {
        let groups = {};

        /**
         * Group accounts by account group and return a new object.
         *
         * @private
         * @param {Object} account
         * @property {Number} account.account_group_id
         * @property {String} account.account_group_name
         * @returns {Object}
         */
        this.accountBalanceData.forEach((account) => {
          // Skip closed accounts, if needed
          if (!this.withClosed && !account.active) {
            return;
          }

          if (!Object.hasOwn(groups, account.account_group_id)) {
            groups[account.account_group_id] = {
              name: account.account_group_name,
              accounts: [],
              sum: 0,
            };
          }

          groups[account.account_group_id].accounts.push(account);
          groups[account.account_group_id].sum += account.sum;
        });

        return groups;
      },

      totalValue() {
        let withClosedAccounts = this.withClosed;
        return this.accountBalanceData
          .filter((account) => withClosedAccounts || account.active)
          .reduce((sum, account) => sum + account.sum, 0);
      },
    },

    created() {
      this.getAccountBalanceData();
    },

    beforeUnmount() {
      // Cancel any pending retry when the component is destroyed
      if (this.cancelPoll) {
        this.cancelPoll();
      }
    },

    methods: {
      getAccountBalanceData: function () {
        // Verify if base currency is set. Without this, there is nothing to calculate.
        if (!this.baseCurrency) {
          this.message = __('widget.card.noBaseCurrency');
          this.state = 'empty';

          return;
        }

        this.state = 'loading';

        this.cancelPoll = pollUntilReady(
          () =>
            axios
              .get(this.route('api.v1.accounts.balance'))
              .then((response) => response.data),
          {
            onBusy: (message) => {
              this.message = message;
            },
            onReady: (data) => {
              this.accountBalanceData = data.accountBalanceData;
              this.message = null;
              this.state = this.accountBalanceData.length ? 'ready' : 'empty';
            },
            onError: () => {
              this.message = null;
              this.state = 'error';
            },
          },
        );
      },

      getRoute: function (account) {
        return this.route('account-entity.show', {
          account_entity: account.id,
        });
      },

      toggleWithInactive: function () {
        this.withClosed = !this.withClosed;
      },
      toFormattedCurrency,
      __,
    },
  };
</script>
