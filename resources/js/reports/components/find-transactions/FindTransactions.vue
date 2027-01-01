<template>
  <div>
    <div
      v-if="filterConflictWarning"
      class="alert alert-warning d-flex align-items-center"
      role="alert"
    >
      <i class="fa fa-triangle-exclamation me-2"></i>
      <span>{{ filterConflictWarning }}</span>
    </div>

    <div class="row">
      <div :class="leftControlPanelCollapsed ? 'd-none' : 'col-sm-3'">
        <div id="findTransactionsActionsCard" class="card mb-3">
          <div class="card-header">
            <div class="card-title">
              {{ __('Actions') }}
            </div>
          </div>
          <ul class="list-group list-group-flush">
            <li
              class="list-group-item d-flex justify-content-between align-items-center"
            >
              <span>
                {{ __('Update') }}
              </span>
              <button
                name="reload"
                type="button"
                class="btn btn-sm btn-primary"
                :disabled="busy || !ready"
                @click="getTransactions"
              >
                <i class="fas fa-fw fa-sync-alt"></i>
              </button>
            </li>
            <table-search-list-item
              v-if="activeTab === 'transaction-list'"
              v-model="listSearch"
            ></table-search-list-item>
            <li
              v-if="selectedCategories.length > 0 || selectedTags.length > 0"
              class="list-group-item d-flex justify-content-between align-items-center"
            >
              <span id="matchingItemsOnlyLabel">
                {{ __('Only count matching items in breakdowns') }}
                <info-popover
                  :subject="__('Only count matching items in breakdowns')"
                  :content="
                    __(
                      'When on, the monthly breakdown, category waterfall, and category charts only count the transaction items that match the active category/tag filters, instead of every item of a matching transaction.',
                    )
                  "
                ></info-popover>
              </span>
              <div class="form-check mb-0">
                <input
                  id="matchingItemsOnlySwitch"
                  v-model="matchingItemsOnly"
                  aria-labelledby="matchingItemsOnlyLabel"
                  class="btn-check"
                  type="checkbox"
                  role="switch"
                />
                <label
                  class="btn btn-sm btn-outline-primary"
                  for="matchingItemsOnlySwitch"
                >
                  <i class="fa fa-fw fa-check"></i>
                </label>
              </div>
            </li>
            <inflation-switch
              v-model="inflationAdjusted"
              :earliest-year="earliestYear"
            ></inflation-switch>
          </ul>
        </div>

        <date-range-filter-card
          :initial-date-from="dateFrom"
          :initial-date-to="dateTo"
          :initial-preset="selectedPreset"
          @update="onUpdateDateRange"
        ></date-range-filter-card>

        <transaction-type-filter-card
          :preset-type-values="selectedTypes"
          @update="onUpdateType($event)"
          @preset-ready="setReadyFlag($event)"
        ></transaction-type-filter-card>

        <find-transaction-select-card
          property="category"
          title="Category"
          placeholder="Select category"
          search-api-path="/api/v1/categories"
          search_label_field="full_name"
          details-api-path="/api/v1/categories/#id#"
          details-label-field="full_name"
          :preset-item-ids="selectedCategories"
          @update="onUpdateCategory($event)"
          @preset-ready="setReadyFlag($event)"
        ></find-transaction-select-card>

        <find-transaction-select-card
          search-api-path="/api/v1/payees"
          property="payee"
          title="Payee"
          placeholder="Select payee"
          details-api-path="/api/v1/payees/#id#"
          :preset-item-ids="selectedPayees"
          @update="onUpdatePayee($event)"
          @preset-ready="setReadyFlag($event)"
        ></find-transaction-select-card>

        <find-transaction-select-card
          search-api-path="/api/v1/accounts"
          property="account"
          title="Account"
          placeholder="Select account"
          details-api-path="/api/v1/accounts/#id#"
          :preset-item-ids="selectedAccounts"
          @update="onUpdateAccount($event)"
          @preset-ready="setReadyFlag($event)"
        ></find-transaction-select-card>

        <find-transaction-select-card
          search-api-path="/api/v1/tags"
          search_label_field="text"
          property="tag"
          title="Tag"
          placeholder="Select tag"
          details-api-path="/api/v1/tags/#id#"
          :preset-item-ids="selectedTags"
          @update="onUpdateTag($event)"
          @preset-ready="setReadyFlag($event)"
        ></find-transaction-select-card>

        <find-transaction-select-card
          search-api-path="/api/v1/investments"
          property="investment"
          title="Investment"
          placeholder="Select investment"
          details-api-path="/api/v1/investments/#id#"
          :preset-item-ids="selectedInvestments"
          @update="onUpdateInvestment($event)"
          @preset-ready="setReadyFlag($event)"
        ></find-transaction-select-card>
      </div>
      <div :class="leftControlPanelCollapsed ? 'col-sm-12' : 'col-sm-9'">
        <div class="left-control-panel-toggle-shell">
          <transaction-report-tabs
            ref="reportTabs"
            :inflation-adjusted="inflationAdjusted"
            :transactions="transactions"
            :busy="busy"
            :not-loaded="notLoaded"
            :matching-items-only="matchingItemsOnly"
            :category-ids="selectedCategories"
            :tag-ids="selectedTags"
            :drill-down-filter="drillDownFilter"
            :list-search="listSearch"
            @drill-down="onMonthlyBreakdownDrillDown"
            @return-to-monthly-breakdown="returnToMonthlyBreakdown"
            @clear-drill-down-filter="clearDrillDownFilter"
            @transaction-deleted="onTransactionDeleted"
            @tab-shown="onTabShown"
          >
            <template #header-prefix>
              <button
                type="button"
                class="btn btn-sm btn-outline-secondary me-2"
                :title="leftControlPanelToggleState.title"
                :aria-label="leftControlPanelToggleState.title"
                :aria-expanded="leftControlPanelToggleState.ariaExpanded"
                @click="toggleLeftControlPanel"
              >
                <i
                  :class="`fas ${leftControlPanelToggleState.iconClass}`"
                  data-left-control-panel-toggle-icon
                ></i>
              </button>
            </template>
          </transaction-report-tabs>
        </div>
      </div>

      <transaction-show-modal></transaction-show-modal>
    </div>
  </div>
</template>

<script>
  import InfoPopover from '@/shared/ui/InfoPopover.vue';
  import { __ } from '@/shared/lib/i18n';
  import {
    processTransaction,
    initializeBootstrapTooltips,
    getArrayParamFromUrl,
    toIsoDateString,
  } from '@/shared/lib/helpers';
  import { loadInflationAdjusted } from '@/shared/lib/inflation';
  import { fetchTransactions } from '@/shared/lib/transactions';
  import { buildFilterCacheKey, buildBreakdownCacheKey } from './helpers';
  import * as toastHelpers from '@/shared/lib/toast';
  import FindTransactionSelectCard from './FindTransactionSelectCard.vue';
  import TransactionTypeFilterCard from './TransactionTypeFilterCard.vue';
  import DateRangeFilterCard from '@/shared/ui/date/DateRangeFilterCard.vue';
  import TransactionReportTabs from '@/shared/ui/reports/TransactionReportTabs.vue';
  import TableSearchListItem from '@/shared/ui/datatable/TableSearchListItem.vue';
  import InflationSwitch from '@/shared/ui/reports/InflationSwitch.vue';
  import TransactionShowModal from '@/transactions/components/display/Modal.vue';
  import { getLeftControlPanelToggleState } from '@/shared/lib/ui/leftControlPanelToggle';
  import presetCalculators from '@/shared/lib/date/presetDates';
  import { readDateRangeParams } from '@/shared/lib/date/dateRangeParams';

  const TRANSACTIONS_CACHE_KEY = 'yaffa_transactions_cache';
  const BREAKDOWN_CACHE_KEY = 'yaffa_breakdown_cache';

  export default {
    name: 'FindTransactions',
    components: {
      InfoPopover,
      'find-transaction-select-card': FindTransactionSelectCard,
      'transaction-type-filter-card': TransactionTypeFilterCard,
      'transaction-show-modal': TransactionShowModal,
      'date-range-filter-card': DateRangeFilterCard,
      'transaction-report-tabs': TransactionReportTabs,
      'inflation-switch': InflationSwitch,
      'table-search-list-item': TableSearchListItem,
    },
    data() {
      const urlParams = new URLSearchParams(window.location.search);
      // Unusable date params are dropped (search runs without them); their warnings are shown in mounted()
      let {
        preset: datePreset,
        dateFrom,
        dateTo,
        warnings: invalidDateParams,
      } = readDateRangeParams(urlParams);
      const hasExplicitDates = !!(dateFrom || dateTo);

      if (datePreset && !hasExplicitDates) {
        const dates = presetCalculators[datePreset](new Date());
        dateFrom = toIsoDateString(dates.start);
        dateTo = toIsoDateString(dates.end);
      }

      return {
        busy: false,
        ready: false,
        leftControlPanelCollapsed: false,
        dateFrom,
        dateTo,
        selectedPreset: hasExplicitDates ? null : datePreset,
        invalidDateParams,
        allTypeValues: Object.keys(window.YAFFA.config.transactionTypes || {}),
        standardTypeValues: Object.values(
          window.YAFFA.config.transactionTypes || {},
        )
          .filter((type) => type.category === 'standard')
          .map((type) => type.value),
        investmentTypeValues: Object.values(
          window.YAFFA.config.transactionTypes || {},
        )
          .filter((type) => type.category === 'investment')
          .map((type) => type.value),
        selectedTypes: this.getUrlParams('types'),
        selectedAccounts: this.getUrlParams('accounts'),
        selectedCategories: this.getUrlParams('categories'),
        selectedPayees: this.getUrlParams('payees'),
        selectedTags: this.getUrlParams('tags'),
        selectedInvestments: this.getUrlParams('investments'),
        // Only relevant while a category/tag filter narrows the result set; scopes the
        // category-based aggregate views (breakdown, waterfall, category charts) to the
        // items that actually matched, instead of every item of a matching transaction.
        matchingItemsOnly: false,
        inflationAdjusted: loadInflationAdjusted(),
        returnTo: this.sanitizeReturnTo(urlParams.get('return_to')),
        initialTab: urlParams.get('tab') || null,
        skippedTransactionLoad: false,
        drillDownFilter: null,
        activeTab: null,
        listSearch: '',
        presetsReady: {
          category: false,
          payee: false,
          account: false,
          tag: false,
          investment: false,
          types: false,
        },
        transactions: [],
        notLoaded: false,
        requestCounter: 0,
        // First year of a restored breakdown cache, while the transactions are not loaded
        cachedEarliestYear: null,
      };
    },
    computed: {
      // First year of the results, to warn about its missing inflation rates
      earliestYear() {
        if (this.transactions.length === 0) {
          return this.cachedEarliestYear;
        }

        return this.transactions.reduce((earliest, { date }) => {
          const year = date instanceof Date ? date.getFullYear() : null;

          return year && (!earliest || year < earliest) ? year : earliest;
        }, null);
      },
      leftControlPanelToggleState() {
        return getLeftControlPanelToggleState(this.leftControlPanelCollapsed);
      },
      // Only treated as an active filter when it's a real subset; the full set is
      // equivalent to "no restriction" and is therefore omitted from requests/URLs.
      typesFilterParam() {
        return this.selectedTypes.length !== this.allTypeValues.length
          ? this.selectedTypes
          : [];
      },
      // Warns about type/other-filter combinations that are guaranteed to return
      // nothing: category/payee/tag only ever apply to standard transactions, and the
      // investment filter only ever applies to investment transactions.
      filterConflictWarning() {
        const hasStandardOnlyFilter =
          this.selectedCategories.length > 0 ||
          this.selectedPayees.length > 0 ||
          this.selectedTags.length > 0;
        const hasInvestmentFilter = this.selectedInvestments.length > 0;

        // An empty selection means "all types" (see TransactionTypeFilterCard)
        const effectiveTypes =
          this.selectedTypes.length === 0
            ? this.allTypeValues
            : this.selectedTypes;
        const hasStandardTypeSelected = effectiveTypes.some((type) =>
          this.standardTypeValues.includes(type),
        );
        const hasInvestmentTypeSelected = effectiveTypes.some((type) =>
          this.investmentTypeValues.includes(type),
        );

        if (hasStandardOnlyFilter && !hasStandardTypeSelected) {
          return __(
            'Category, payee, and tag filters only apply to deposits, withdrawals and transfers, but none of these types is selected. This combination will not return any results.',
          );
        }

        if (hasInvestmentFilter && !hasInvestmentTypeSelected) {
          return __(
            'The investment filter only applies to investment transactions, but no investment transaction type is selected. This combination will not return any results.',
          );
        }

        return null;
      },
    },

    watch: {
      // When all preselected filters are ready, get the transactions
      ready: function (newReady) {
        if (newReady) {
          // When returning to monthly-breakdown, check if the breakdown component
          // has its own lightweight cache — skip heavy transaction cache parsing
          if (
            this.initialTab === 'monthly-breakdown' &&
            this.hasBreakdownCache()
          ) {
            this.skippedTransactionLoad = true;
            return;
          }
          if (this.initialTab && this.loadFromCache()) {
            return;
          }
          this.getTransactions();
        }
      },
    },

    mounted() {
      // Auto-switch to requested tab (e.g. from monthly breakdown drill-down)
      if (this.initialTab) {
        this.$nextTick(() => this.$refs.reportTabs.showTab(this.initialTab));
      }

      if (this.invalidDateParams.length > 0) {
        this.invalidDateParams.forEach((message) =>
          toastHelpers.showErrorToast(message),
        );
        this.rebuildUrl(this.initialTab, this.returnTo);
      }

      this.ready = true;

      initializeBootstrapTooltips(this.$el);
    },

    updated() {
      initializeBootstrapTooltips(this.$el);
    },

    methods: {
      onTabShown(tabId) {
        this.activeTab = tabId;

        // Keep tab selection reflected in URL
        this.rebuildUrl(tabId, this.returnTo);

        // Lazily load all transactions if they were skipped for the breakdown tab
        if (tabId !== 'monthly-breakdown') {
          if (this.skippedTransactionLoad && this.transactions.length === 0) {
            this.skippedTransactionLoad = false;
            this.getTransactions();
          }
        } else if (this.drillDownFilter) {
          this.drillDownFilter = null;
          this.rebuildUrl('monthly-breakdown');
        }
      },
      toggleLeftControlPanel() {
        this.leftControlPanelCollapsed = !this.leftControlPanelCollapsed;
      },
      setReadyFlag(event) {
        this.presetsReady[event] = true;
        this.ready = Object.values(this.presetsReady).every(
          (item) => item === true,
        );
      },
      onUpdateDateRange(event) {
        this.drillDownFilter = null;
        this.dateFrom = event.dateFrom;
        this.dateTo = event.dateTo;
        this.selectedPreset = event.preset || null;
        this.rebuildUrl();
      },
      onUpdateType(event) {
        this.drillDownFilter = null;
        this.selectedTypes = event;
        this.rebuildUrl();
      },
      onUpdateCategory(event) {
        this.drillDownFilter = null;
        this.selectedCategories = event;
        this.rebuildUrl();
      },
      onUpdatePayee(event) {
        this.drillDownFilter = null;
        this.selectedPayees = event;
        this.rebuildUrl();
      },
      onUpdateAccount(event) {
        this.drillDownFilter = null;
        this.selectedAccounts = event;
        this.rebuildUrl();
      },
      onUpdateTag(event) {
        this.drillDownFilter = null;
        this.selectedTags = event;
        this.rebuildUrl();
      },
      onUpdateInvestment(event) {
        this.drillDownFilter = null;
        this.selectedInvestments = event;
        this.rebuildUrl();
      },
      onMonthlyBreakdownDrillDown(event) {
        // Keep original query context and apply a lightweight in-memory filter for list view.
        this.drillDownFilter = {
          month: event.dateFrom.slice(0, 7),
          categories: [
            ...new Set((event.categories || []).map((id) => String(id))),
          ],
        };

        this.rebuildUrl('transaction-list');
        if (this.skippedTransactionLoad && this.transactions.length === 0) {
          this.skippedTransactionLoad = false;
          this.getTransactions({ keepDrillDown: true });
        }

        this.$nextTick(() => this.$refs.reportTabs.showTab('transaction-list'));
      },
      returnToMonthlyBreakdown() {
        this.$nextTick(() =>
          this.$refs.reportTabs.showTab('monthly-breakdown'),
        );
      },
      clearDrillDownFilter() {
        if (!this.drillDownFilter) {
          return;
        }

        this.drillDownFilter = null;
        this.rebuildUrl('transaction-list', this.returnTo);
      },
      rebuildUrl(tab = null, returnTo = null) {
        let params = [];

        // Date filter: use preset key when active, explicit dates otherwise
        if (this.selectedPreset) {
          params.push('date_preset=' + encodeURIComponent(this.selectedPreset));
        } else {
          if (this.dateFrom) {
            params.push('date_from=' + this.dateFrom);
          }
          if (this.dateTo) {
            params.push('date_to=' + this.dateTo);
          }
        }

        // Transaction types: only encode when a real subset is selected, since the
        // default (no URL parameter) already means "search all types"
        const types = this.typesFilterParam.map(
          (item) => 'types[]=' + encodeURIComponent(item),
        );
        params.push(...types);

        // Accounts
        const accounts = this.selectedAccounts.map(
          (item) => 'accounts[]=' + item,
        );
        params.push(...accounts);

        // Categories
        const categories = this.selectedCategories.map(
          (item) => 'categories[]=' + item,
        );
        params.push(...categories);

        // Payees
        const payees = this.selectedPayees.map((item) => 'payees[]=' + item);
        params.push(...payees);

        // Tags
        const tags = this.selectedTags.map((item) => 'tags[]=' + item);
        params.push(...tags);

        // Investments
        const investments = this.selectedInvestments.map(
          (item) => 'investments[]=' + item,
        );
        params.push(...investments);

        if (tab) {
          params.push('tab=' + encodeURIComponent(tab));
        }

        if (returnTo) {
          params.push('return_to=' + encodeURIComponent(returnTo));
        }

        window.history.pushState(
          '',
          '',
          window.location.origin +
            window.location.pathname +
            '?' +
            params.join('&'),
        );
      },

      getCacheKey() {
        return buildFilterCacheKey({
          date_from: this.dateFrom,
          date_to: this.dateTo,
          accounts: this.selectedAccounts,
          categories: this.selectedCategories,
          payees: this.selectedPayees,
          tags: this.selectedTags,
          types: this.typesFilterParam,
          investments: this.selectedInvestments,
        });
      },

      loadFromCache() {
        try {
          const cached = sessionStorage.getItem(TRANSACTIONS_CACHE_KEY);
          if (!cached) return false;
          const { key, data } = JSON.parse(cached);
          if (key !== this.getCacheKey()) return false;
          this.transactions = data.map(processTransaction);
          return true;
        } catch (e) {
          console.warn('Failed to load transactions from cache:', e);
          return false;
        }
      },

      saveToCache(data) {
        try {
          sessionStorage.setItem(
            TRANSACTIONS_CACHE_KEY,
            JSON.stringify({
              key: this.getCacheKey(),
              data: data,
            }),
          );
        } catch (e) {
          console.warn('Failed to save transactions to cache:', e);
        }
      },

      hasBreakdownCache() {
        try {
          const cached = sessionStorage.getItem(BREAKDOWN_CACHE_KEY);
          if (!cached) return false;
          const { key, categoryData } = JSON.parse(cached);
          if (key !== buildBreakdownCacheKey()) return false;

          // Value keys are YYYY-MM months
          const years = Object.values(categoryData || {}).flatMap((entry) =>
            Object.keys(entry.values || {}).map((month) =>
              Number(month.slice(0, 4)),
            ),
          );
          this.cachedEarliestYear = years.length ? Math.min(...years) : null;
          return true;
        } catch (e) {
          console.warn('Failed to check breakdown cache:', e);
          return false;
        }
      },

      removeTransactionFromCache(transactionId) {
        try {
          const cached = sessionStorage.getItem(TRANSACTIONS_CACHE_KEY);
          if (!cached) {
            return;
          }

          const payload = JSON.parse(cached);
          if (!Array.isArray(payload?.data)) {
            return;
          }

          payload.data = payload.data.filter(
            (transaction) => Number(transaction.id) !== Number(transactionId),
          );

          sessionStorage.setItem(
            TRANSACTIONS_CACHE_KEY,
            JSON.stringify(payload),
          );
        } catch (e) {
          console.warn('Failed to update transactions cache:', e);
        }
      },

      invalidateBreakdownCache() {
        try {
          sessionStorage.removeItem(BREAKDOWN_CACHE_KEY);
        } catch (e) {
          console.warn('Failed to invalidate breakdown cache:', e);
        }
      },

      onTransactionDeleted(transactionId) {
        const previousCount = this.transactions.length;
        this.transactions = this.transactions.filter(
          (transaction) => Number(transaction.id) !== Number(transactionId),
        );

        if (this.transactions.length === previousCount) {
          return;
        }

        this.removeTransactionFromCache(transactionId);
        this.invalidateBreakdownCache();
      },

      getTransactions(options = null) {
        const keepDrillDown = !!(options && options.keepDrillDown === true);
        const requestId = ++this.requestCounter;
        // False once a newer search superseded this request
        const isCurrent = () => requestId === this.requestCounter;
        this.busy = true;
        if (!keepDrillDown) {
          this.drillDownFilter = null;
        }

        fetchTransactions(
          {
            date_from: this.dateFrom,
            date_to: this.dateTo,
            accounts: this.selectedAccounts,
            categories: this.selectedCategories,
            payees: this.selectedPayees,
            tags: this.selectedTags,
            types: this.typesFilterParam,
            investments: this.selectedInvestments,
          },
          isCurrent,
        )
          .then((transactions) => {
            if (!isCurrent()) {
              return;
            }

            this.notLoaded = transactions === null;
            // Only cache when this is the original query, not a drill-down
            if (transactions && !this.returnTo) {
              this.saveToCache(transactions);
            }
            this.transactions = (transactions ?? []).map(processTransaction);
            this.cachedEarliestYear = null;
          })
          .catch((error) => {
            toastHelpers.showErrorToast(
              __('Could not load the transactions: :error', {
                error: error,
              }),
            );
          })
          .finally(() => {
            if (isCurrent()) {
              this.busy = false;
            }
          });
      },

      sanitizeReturnTo(value) {
        if (!value) return null;
        // Only allow relative paths starting with /
        if (value.startsWith('/') && !value.startsWith('//')) return value;
        return null;
      },

      /**
       * This helper function is intended to provide flexibility in getting URL parameters, in terms of various array formats.
       * E.g. if paramName is 'tags', it should return anything that is in the URL like: 'tags[]' or 'tags[0]'
       *
       * @param paramName
       * @returns {string[]} Array of URL parameters
       */
      getUrlParams(paramName) {
        return getArrayParamFromUrl(
          new URLSearchParams(window.location.search),
          paramName,
        );
      },
      __,
    },
  };
</script>
