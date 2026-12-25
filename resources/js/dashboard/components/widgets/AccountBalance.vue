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
      <li
        class="list-group-item d-flex justify-content-between align-items-baseline fw-bold"
      >
        <span>{{ __('widget.accountBalance.total') }}</span>
        <span class="fs-4" :class="{ 'text-danger': totalValue < 0 }">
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
          class="collapse"
          aria-expanded="false"
        >
          <!-- The margin is inside, so it is a part of the animated height -->
          <div class="list-group mt-3">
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
        </div>
      </li>
    </ul>

    <!-- Only when there is something to include -->
    <template v-if="state === 'ready' && hasClosedAccounts" #footer>
      <div class="form-check form-switch mb-0">
        <input
          id="accountBalanceIncludeClosed"
          v-model="withClosed"
          class="form-check-input"
          type="checkbox"
          role="switch"
        />
        <label class="form-check-label" for="accountBalanceIncludeClosed">
          {{ __('widget.accountBalance.includeClosed') }}
        </label>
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

      hasClosedAccounts() {
        return this.accountBalanceData.some((account) => !account.active);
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

      toFormattedCurrency,
      __,
    },
  };
</script>
