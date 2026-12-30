<template>
  <div id="transactionFormInvestment" :data-loaded="formLoaded">
    <AlertErrors
      :form="form"
      :message="__('There were some problems with your input.')"
    />

    <form accept-charset="UTF-8" autocomplete="off" @submit.prevent="onSubmit">
      <template-fields
        v-if="isTemplate"
        v-model:name="templateName"
        v-model:is-featured="templateIsFeatured"
        :notices="templateInfo?.notices || []"
        :errors="form.errors"
      ></template-fields>
      <div class="d-xl-flex column-gap-3">
        <div id="transaction-type-card" class="card mb-3 type-card">
          <div class="card-header">
            <div class="card-title">
              <label for="transaction_type">{{ __('Transaction type') }}</label>
              <info-popover
                icon="fa-lock"
                :subject="__('Transaction type')"
                :content="
                  __(
                    'These settings cannot be changed after saving the transaction.',
                  )
                "
              ></info-popover>
            </div>
          </div>
          <div class="card-body d-flex flex-column">
            <select
              id="transaction_type"
              :value="form.transaction_type"
              class="form-select"
              :disabled="!isBaseSettingsEditsAllowed"
              @change="transactionTypeChanged($event)"
            >
              <option
                v-for="item in transactionTypes"
                :key="item.value"
                :value="item.value"
              >
                {{ item.name }}
              </option>
            </select>
            <div v-if="!simplified" class="border-top mt-3 mt-xl-auto pt-3">
              <input
                id="checkbox-investment-transaction-schedule"
                v-model="form.schedule"
                class="btn-check"
                :disabled="form.reconciled || !isBaseSettingsEditsAllowed"
                type="checkbox"
                autocomplete="off"
                value="1"
              />
              <label
                class="btn btn-outline-primary w-100 text-xl-start"
                dusk="checkbox-transaction-schedule"
                for="checkbox-investment-transaction-schedule"
                :title="
                  action === 'replace'
                    ? __(
                        'You cannot change schedule settings for this type of action',
                      )
                    : ''
                "
                :data-bs-toggle="action === 'replace' ? 'tooltip' : ''"
              >
                <span class="fa-solid fa-fw fa-arrows-rotate me-1"></span>
                {{ __('Scheduled') }}
              </label>
            </div>
          </div>
        </div>

        <div
          id="transaction-properties-card"
          class="card mb-3 flex-grow-1 properties-card"
        >
          <div class="card-header">
            <div class="card-title">{{ __('Properties') }}</div>
          </div>
          <div class="card-body">
            <div v-if="selectDataError" class="alert alert-danger mb-3">
              {{ __('Could not load the account and investment lists.') }}
              <button
                type="button"
                class="btn btn-sm btn-outline-danger ms-2"
                @click="retrySelectData"
              >
                {{ __('Retry') }}
              </button>
            </div>
            <div class="row g-3">
              <div class="col-12 col-md">
                <label for="account" class="form-label">
                  {{ __('Account') }}
                </label>
                <select id="account" class="form-select"></select>
              </div>
              <div class="col-12 col-md">
                <label for="investment" class="form-label">
                  {{ __('Investment') }}
                </label>
                <info-popover
                  :subject="__('Investment')"
                  :content="
                    __(
                      'The currency of the account and the investment must be the same. This will limit the account and investment options available in the dropdowns.',
                    )
                  "
                ></info-popover>
                <select id="investment" class="form-select"></select>
              </div>
              <div
                v-if="!isTemplate"
                class="col-12 col-md-4 col-xl-3"
                :class="form.errors.has('date') ? 'has-error' : ''"
              >
                <label class="form-label" for="investment-date">
                  {{ __('Date') }}
                  <small v-if="form.schedule" class="text-muted fw-normal">
                    {{ __('Set by the schedule') }}
                  </small>
                </label>
                <input
                  id="investment-date"
                  v-model="dateInput"
                  type="date"
                  max="9999-12-31"
                  class="form-control"
                  :disabled="form.schedule"
                />
                <catch-up-schedule-option
                  v-if="action === 'enter'"
                  id="checkbox-investment-catch-up-schedule"
                  v-model="form.catch_up_schedule"
                  class="mt-2"
                  :may-close="catchUpMayCloseSchedule"
                ></catch-up-schedule-option>
              </div>
              <div class="w-100 m-0"></div>
              <div
                class="col-12 col-md"
                :class="form.errors.has('comment') ? 'has-error' : ''"
              >
                <label for="investment-comment" class="form-label">
                  {{ __('Comment') }}
                </label>
                <input
                  id="investment-comment"
                  v-model="form.comment"
                  class="form-control"
                  maxlength="255"
                  type="text"
                />
              </div>
              <div v-if="!isTemplate" class="col-12 col-md-auto align-self-end">
                <input
                  id="checkbox-investment-transaction-reconciled"
                  v-model="form.reconciled"
                  class="btn-check"
                  :disabled="form.schedule"
                  type="checkbox"
                  autocomplete="off"
                  value="1"
                />
                <label
                  class="btn btn-outline-success w-100"
                  for="checkbox-investment-transaction-reconciled"
                >
                  <span class="fa fa-check me-1"></span>
                  {{ __('Reconciled') }}
                </label>
              </div>
              <div v-if="reactivated.length > 0" class="col-12">
                <div class="form-check">
                  <input
                    id="checkbox-deactivate-reactivated"
                    v-model="deactivateAfterSave"
                    class="form-check-input"
                    type="checkbox"
                  />
                  <label
                    class="form-check-label"
                    for="checkbox-deactivate-reactivated"
                  >
                    {{
                      reactivated.length === 1
                        ? __('One-time use: keep item inactive')
                        : __('One-time use: keep items inactive')
                    }}
                  </label>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <transaction-schedule
        v-if="form.schedule"
        :is-schedule="form.schedule"
        :schedule="form.schedule_config"
        :form="form"
        @update:schedule="Object.assign(form.schedule_config, $event)"
      ></transaction-schedule>

      <transaction-schedule
        v-if="form.schedule && action === 'replace'"
        ref="scheduleOriginal"
        :with-checkbox="true"
        :title="__('Update base schedule')"
        :allow-customization="false"
        :is-schedule="form.schedule"
        :schedule="form.original_schedule_config"
        :form="form"
        field-prefix="original_schedule_config"
        @update:schedule="Object.assign(form.original_schedule_config, $event)"
      ></transaction-schedule>

      <div id="transaction-amounts-card" class="card mb-3">
        <div class="card-header">
          <div class="card-title">
            {{ __('Amounts') }}
          </div>
        </div>
        <div class="card-body">
          <div class="row">
            <div class="col-md-4 mb-3">
              <div class="form-group">
                <label for="transaction_quantity" class="form-label">
                  {{ __('Quantity') }}
                </label>
                <MathInput
                  id="transaction_quantity"
                  v-model="form.config.quantity"
                  class="form-control"
                  :disabled="!transactionTypeSettings.quantity"
                ></MathInput>
              </div>
            </div>
            <div class="col-md-4 mb-3">
              <div class="form-group focus-zoom">
                <label for="transaction_price" class="form-label">
                  {{ __('Price') }}
                </label>
                <div class="input-group">
                  <span v-if="currency" class="input-group-text">
                    {{ getCurrencySymbol(locale, currency.iso_code) }}
                  </span>
                  <MathInput
                    id="transaction_price"
                    v-model="form.config.price"
                    class="form-control"
                    :disabled="!transactionTypeSettings.price"
                    @input="onPriceChange"
                  ></MathInput>
                  <span
                    v-if="existingPriceForDate !== null"
                    class="input-group-text existing-price-label"
                    :title="__('Existing price for this date. Click to apply.')"
                    data-bs-toggle="tooltip"
                    data-bs-placement="top"
                    @click="form.config.price = existingPriceForDate"
                    >{{
                      toFormattedCurrency(
                        existingPriceForDate,
                        locale,
                        investment_currency,
                      )
                    }}</span
                  >
                  <!-- Toggle checkbox as button addon -->
                  <input
                    v-if="
                      shouldShowStorePriceCheckbox &&
                      existingPriceForDate === null
                    "
                    id="store_price_checkbox"
                    v-model="storePriceEnabled"
                    class="btn-check"
                    type="checkbox"
                    autocomplete="off"
                  />
                  <label
                    v-if="
                      shouldShowStorePriceCheckbox &&
                      existingPriceForDate === null
                    "
                    class="btn btn-secondary"
                    :class="{
                      active: storePriceEnabled,
                    }"
                    for="store_price_checkbox"
                    :title="
                      __(
                        'Store this value as the investment price for this date',
                      )
                    "
                    data-bs-toggle="tooltip"
                    data-bs-placement="top"
                  >
                    {{ __('Store price') }}
                  </label>
                </div>
              </div>
            </div>
            <div class="col-md-4 mb-3">
              <div class="form-group">
                <label for="transaction_dividend" class="form-label">
                  {{ __('Dividend') }}
                </label>
                <div class="input-group">
                  <span v-if="currency" class="input-group-text">
                    {{ getCurrencySymbol(locale, currency.iso_code) }}
                  </span>
                  <MathInput
                    id="transaction_dividend"
                    v-model="form.config.dividend"
                    class="form-control"
                    :disabled="!transactionTypeSettings.dividend"
                  ></MathInput>
                </div>
              </div>
            </div>
          </div>
          <div class="row">
            <div class="col-md-4 mb-3">
              <div class="form-group">
                <label for="transaction_commission" class="form-label">
                  {{ __('Commission') }}
                </label>
                <div class="input-group">
                  <span v-if="currency" class="input-group-text">
                    {{ getCurrencySymbol(locale, currency.iso_code) }}
                  </span>
                  <MathInput
                    id="transaction_commission"
                    v-model="form.config.commission"
                    class="form-control"
                  ></MathInput>
                </div>
              </div>
            </div>
            <div class="col-md-4 mb-3">
              <div class="form-group">
                <label for="transaction_tax" class="form-label">
                  {{ __('Tax') }}
                </label>
                <div class="input-group">
                  <span v-if="currency" class="input-group-text">
                    {{ getCurrencySymbol(locale, currency.iso_code) }}
                  </span>
                  <MathInput
                    id="transaction_tax"
                    v-model="form.config.tax"
                    class="form-control"
                  ></MathInput>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <transaction-form-footer
        v-model:callback="callback"
        id-prefix="transactionFormInvestment"
        :form="form"
        :callback-options="activeCallbackOptions"
        :show-callback="!fromModal && !isTemplate"
        @cancel="onCancel"
      >
        <section class="transaction-form-check">
          <div class="fw-bold">{{ __('Total cash flow value') }}</div>
          <span v-if="currency" dusk="transaction-total-value">
            {{ toFormattedCurrency(total, locale, currency) }}
          </span>
          <span v-else>{{ total }}</span>
        </section>
      </transaction-form-footer>
    </form>
  </div>
</template>

<script>
  import CatchUpScheduleOption from './CatchUpScheduleOption.vue';
  import InfoPopover from '@/shared/ui/InfoPopover.vue';
  import Decimal from 'decimal.js';
  import MathInput from '@/shared/ui/form/MathInput.vue';
  import { confirmAction } from '@/shared/lib/confirm';

  import Form from 'vform';
  import templateForm from '@/transaction-templates/templateForm';
  import transactionForm from '@/transactions/lib/transactionFormMixin';
  import { toFormAmount } from '@/transactions/lib/transactionForm';
  import TemplateFields from '@/transaction-templates/components/TemplateFields.vue';
  import { AlertErrors } from 'vform/src/components/bootstrap5';

  import TransactionFormFooter from './TransactionFormFooter.vue';
  import TransactionSchedule from './TransactionSchedule.vue';

  import {
    toIsoDateString,
    initializeBootstrapTooltips,
  } from '@/shared/lib/helpers';
  import {
    __,
    getCurrencySymbol,
    toFormattedCurrency,
  } from '@/shared/lib/i18n';
  import { markRaw } from 'vue';
  import {
    createLocalSelect,
    lockSelect,
    unlockSelect,
    setSelected,
    clearSelect,
  } from '@/shared/lib/tom-select';
  import {
    investmentUsage,
    investmentAccountUsage,
    rankByUsage,
    searchEntities,
  } from '@/shared/lib/select-data';

  export default {
    components: {
      CatchUpScheduleOption,
      InfoPopover,
      TemplateFields,
      TransactionFormFooter,
      TransactionSchedule,
      MathInput,
      AlertErrors,
    },

    mixins: [templateForm, transactionForm],

    props: {
      action: String,
      initialCallback: {
        type: String,
        default: 'create',
      },
      transaction: Object,
      simplified: {
        // If true, no schedule option is shown
        type: Boolean,
        default: false,
      },
      fromModal: {
        // If true, the form is shown in a modal, which controls a few parts of the form
        // - availability of callback options
        type: Boolean,
        default: false,
      },
      locale: {
        type: String,
        default: window.YAFFA.userSettings.locale,
      },
      aiDocumentId: {
        type: Number,
        default: null,
      },
      swalTargetSelector: {
        type: String,
        default: 'body',
      },
    },

    emits: ['cancel', 'success'],

    data() {
      let data = {};

      // Main form data
      data.form = new Form({
        transaction_type: 'buy',
        config_type: 'investment',
        date: toIsoDateString(),
        comment: null,
        schedule: false,
        reconciled: false,
        catch_up_schedule: false,
        config: {
          account_id: null,
          investment_id: null,
          quantity: null,
          price: null,
          commission: null,
          tax: null,
          dividend: null,
        },
        schedule_config: {
          frequency: 'DAILY',
          interval: 1,
        },
        ai_document_id: null,
        transaction_template_id: null,
      });

      // Other values
      data.account_currency = null;
      data.investment_currency = null;

      // Store price feature related data
      data.storePriceEnabled = false;
      data.existingPriceForDate = null;
      data.priceCheckTimeout = null;

      // Possible callback options
      data.callbackOptions = [
        {
          value: 'create',
          label: __('callback.newTransaction'),
          enabled: true,
        },
        {
          value: 'clone',
          label: __('callback.cloneTransaction'),
          enabled: true,
        },
        {
          value: 'show',
          label: __('callback.showTransaction'),
          enabled: true,
        },
        {
          value: 'returnToPrimaryAccount',
          label: __('callback.returnToPrimaryAccount'),
          enabled: true,
        },
        {
          value: 'returnToInvestment',
          label: __('callback.returnToInvestment'),
          enabled: true,
        },
        {
          value: 'returnToAiDocuments',
          label: __('callback.returnToAiDocuments'),
          // Only when finalizing an AI document
          enabled: this.action === 'finalize' && this.aiDocumentId !== null,
        },
        {
          value: 'returnToDashboard',
          label: __('callback.returnToDashboard'),
          enabled: true,
        },
        {
          value: 'back',
          label: __('callback.returnToPreviousPage'),
          enabled: true,
        },
      ];

      return data;
    },

    computed: {
      // Uses exact decimal arithmetic: config.price/commission/tax/dividend arrive
      // from the API as decimal strings (MoneyCast), which native `+` would silently
      // string-concatenate instead of add.
      total() {
        const quantity = new Decimal(this.form.config.quantity || 0);
        const price = new Decimal(this.form.config.price || 0);
        const dividend = new Decimal(this.form.config.dividend || 0);
        const commission = new Decimal(this.form.config.commission || 0);
        const tax = new Decimal(this.form.config.tax || 0);

        return quantity
          .times(price)
          .plus(dividend)
          .minus(
            commission
              .plus(tax)
              // Taxes and commissions are added to the value when the transaction is a buy
              .times(this.transactionTypeSettings.amount_multiplier || 0),
          )
          .toNumber();
      },

      transactionTypeSettings() {
        return (
          this.transactionTypes.find(
            (item) => item.value === this.form.transaction_type,
          ) || {}
        );
      },

      currency() {
        return this.account_currency || this.investment_currency;
      },

      // Do we allow the user to edit the base settings?
      isBaseSettingsEditsAllowed() {
        return ['create', 'clone', 'finalize', 'template'].includes(
          this.action,
        );
      },

      // Should we show the "Store this as a price" checkbox?
      shouldShowStorePriceCheckbox() {
        return (
          ['create', 'clone', 'finalize'].includes(this.action) &&
          !this.form.schedule &&
          this.transactionTypeSettings.price &&
          // At the moment, overwriting is not supported
          !this.existingPriceForDate
        );
      },
    },

    watch: {
      // Check for existing price when date changes
      'form.date': function () {
        this.checkExistingPrice();
      },

      // Check for existing price when investment changes
      'form.config.investment_id': function () {
        this.checkExistingPrice();
      },

      transaction(transaction) {
        this.formLoaded = false;

        // Not form.update(): it only overwrites the keys it is given, so what the next transaction does not
        // set would keep the user's unsaved input. It would also move the isDirty() baseline before the
        // presets below have settled. Note that reset() goes back to that baseline, i.e. to the previously
        // loaded transaction (see markFormClean()), not to an empty form.
        this.form.reset();

        // Copy values of existing transaction into component form data
        this.initializeTransaction();

        // Load default value for accounts
        const accountReady = this.getDefaultAccountDetails(
          transaction.config.account_id,
        );

        // Load default value for investment, or clear if not set
        let investmentReady;
        if (transaction.config.investment_id) {
          investmentReady = this.getDefaultInvestmentDetails(
            transaction.config.investment_id,
          );
        } else {
          this.clearInvestmentDropdown();
        }

        // Snapshot the settled post-load state as the isDirty() baseline - see
        // markFormClean(). The async presets above set config.account_id/investment_id
        // and the currencies that depend on them, so this must wait for both to settle
        // rather than snapshotting right after initializeTransaction().
        this.markCleanWhenSettled(accountReady, investmentReady);
      },

      existingPriceForDate(value) {
        if (value !== null) {
          this.$nextTick(() => {
            initializeBootstrapTooltips();
          });
        }
      },
    },

    created() {
      // Load transaction types from window global context first
      const transactionTypesConfig = window.YAFFA.config.transactionTypes || {};

      // Filter and map investment types to component format
      this.transactionTypes = Object.values(transactionTypesConfig)
        .filter((type) => type.category === 'investment')
        .map((type) => ({
          name: type.label,
          value: type.value,
          quantity: ['buy', 'sell', 'add_shares', 'remove_shares'].includes(
            type.value,
          ),
          price: ['buy', 'sell'].includes(type.value),
          dividend: ['dividend', 'interest_yield'].includes(type.value),
          amount_multiplier: type.amount_multiplier,
        }));

      // Copy values of existing transaction into component form data
      this.initializeTransaction();

      // Check for various default values in URL
      const urlParams = new URLSearchParams(window.location.search);
      if (urlParams.get('account')) {
        this.form.config.account_id = urlParams.get('account');
      }
      if (urlParams.get('investment')) {
        this.form.config.investment_id = urlParams.get('investment');
      }

      // Set form action
      this.form.action = this.action;
      this.form.ai_document_id = this.aiDocumentId;
      this.form.transaction_template_id = this.transactionTemplateId;

      // The shared reference data behind the selects (not reactive: it is read on demand)
      this.selectData = null;
      this.pendingActivations = [];
      this.loadReferenceData();
    },

    mounted() {
      this.accountSelect = markRaw(
        createLocalSelect(document.getElementById('account'), {
          suggestions: () => this.accountSuggestions(),
          search: (term) =>
            this.toItems(searchEntities(this.accountCandidates(true), term)),
          searchLabel: () => this.groupLabel('Matches', 'investment'),
          placeholder: __('Select account'),
          onSelect: (item) => this.onAccountPicked(item),
          onClear: () => {
            this.form.config.account_id = null;
            this.account_currency = null;
          },
        }),
      );

      this.investmentSelect = markRaw(
        createLocalSelect(document.getElementById('investment'), {
          suggestions: () => this.investmentSuggestions(),
          // The symbol is searchable as the entity's alias
          search: (term) =>
            this.toItems(searchEntities(this.investmentCandidates(true), term)),
          searchLabel: () => this.groupLabel('Matches', 'account'),
          // Investment names and symbols are user data: always escaped
          renderOption: (data, escape) =>
            `<div>${escape(data.text)} <span class="text-muted">(${escape(data.symbol)})</span>` +
            (data.active === false
              ? ` <span class="badge text-bg-secondary ms-1">${escape(__('inactive'))}</span>`
              : '') +
            '</div>',
          placeholder: __('Select investment'),
          onSelect: (item) => this.onInvestmentPicked(item),
          onClear: () => {
            this.investment_currency = null;
            this.form.config.investment_id = null;
            // Reset price-related data when investment is cleared
            this.existingPriceForDate = null;
            this.storePriceEnabled = false;
          },
        }),
      );

      if (!this.selectData) {
        lockSelect(this.accountSelect, __('Loading…'));
        lockSelect(this.investmentSelect, __('Loading…'));
      }

      // Load default values for account and investment
      const accountReady = this.getDefaultAccountDetails(
        this.form.config.account_id,
      );
      const investmentReady = this.getDefaultInvestmentDetails(
        this.form.config.investment_id,
      );

      // Initial sync between schedules, if applicable
      this.syncScheduleStartDate(this.form.schedule_config.start_date);

      // Initialize tooltips
      initializeBootstrapTooltips();

      // Snapshot the settled post-load state (both account/investment details loaded
      // and synced into form.config) as the isDirty() baseline.
      this.markCleanWhenSettled(accountReady, investmentReady);
    },

    beforeUnmount() {
      this.accountSelect?.destroy();
      this.investmentSelect?.destroy();
    },

    methods: {
      // Hook of loadReferenceData()
      unlockSelects() {
        if (this.accountSelect?.isLocked) {
          unlockSelect(this.accountSelect, __('Select account'));
          unlockSelect(this.investmentSelect, __('Select investment'));
        }
      },

      // Retry a failed load, then apply the presets that were waiting for it
      retrySelectData() {
        this.loadReferenceData().then(() =>
          this.markCleanWhenSettled(
            this.getDefaultAccountDetails(this.form.config.account_id),
            this.getDefaultInvestmentDetails(this.form.config.investment_id),
          ),
        );
      },

      // Active accounts in the selected investment's currency (all, if none is selected). With
      // `withInactive`, inactive ones are included too: they are found by search and reactivated on pick.
      accountCandidates(withInactive = false) {
        if (!this.selectData) {
          return [];
        }
        const currencyId = this.investment_currency?.id;

        return this.selectData.accounts.filter(
          (a) =>
            (withInactive || a.active) &&
            (!currencyId || a.currency_id === currencyId),
        );
      },

      // Active investments in the selected account's currency (all, if none is selected)
      investmentCandidates(withInactive = false) {
        if (!this.selectData) {
          return [];
        }
        const currencyId = this.account_currency?.id;

        return this.selectData.investments
          .filter(
            (i) =>
              (withInactive || i.active) &&
              (!currencyId || i.currency_id === currencyId),
          )
          .map((i) => ({ ...i, alias: i.symbol }));
      },

      toItems(entities) {
        return entities.map((e) => ({ ...e, text: e.name }));
      },

      // "Other" / "Matches", with a suffix while the other side's currency limits the list
      groupLabel(label, otherSide) {
        const selected =
          otherSide === 'investment'
            ? this.investment_currency
            : this.account_currency;

        return selected
          ? `${__(label)} - ${
              otherSide === 'investment'
                ? __('matching investment currency')
                : __('matching account currency')
            }`
          : __(label);
      },

      rankedGroups(candidates, usageMap, otherSide) {
        const { mostUsed, recent, fill } = rankByUsage(candidates, usageMap);

        return [
          { id: 'most-used', label: __('Most used'), items: mostUsed },
          { id: 'recent', label: __('Recent'), items: recent },
          {
            id: 'other',
            label: this.groupLabel('Other', otherSide),
            items: fill,
          },
        ].map((g) => ({ ...g, items: this.toItems(g.items) }));
      },

      accountSuggestions() {
        if (!this.selectData) {
          return [];
        }

        return this.rankedGroups(
          this.accountCandidates(),
          investmentAccountUsage(this.selectData.usage, {
            investmentId: this.form.config.investment_id,
            transactionType: this.form.transaction_type,
          }),
          'investment',
        );
      },

      investmentSuggestions() {
        if (!this.selectData) {
          return [];
        }

        return this.rankedGroups(
          this.investmentCandidates(),
          investmentUsage(this.selectData.usage, {
            accountId: this.form.config.account_id,
          }),
          'account',
        );
      },

      // Store the selected account and take its currency from the preloaded data. Returns a promise, so
      // presets can wait for it before the form is treated as loaded.
      onAccountSelected(id) {
        this.form.config.account_id = Number(id);

        return this.selectDataReady.then(() => {
          const account = this.selectData.accounts.find(
            (a) => a.id === Number(id),
          );
          this.account_currency =
            this.selectData.currencies.get(account?.currency_id) ?? null;
        });
      },

      onInvestmentSelected(id) {
        this.form.config.investment_id = Number(id);

        return this.selectDataReady.then(() => {
          const investment = this.selectData.investments.find(
            (i) => i.id === Number(id),
          );
          this.investment_currency =
            this.selectData.currencies.get(investment?.currency_id) ?? null;
        });
      },

      // A user's pick: an inactive entity is reactivated first
      onAccountPicked(item) {
        this.onAccountSelected(item.id);
        this.reactivateIfInactive(
          item,
          'accounts',
          () => this.form.config.account_id === Number(item.id),
          () => {
            this.accountSelect.clear(true);
            this.form.config.account_id = null;
            this.account_currency = null;
          },
        );
      },

      onInvestmentPicked(item) {
        this.onInvestmentSelected(item.id);
        this.reactivateIfInactive(
          item,
          'investments',
          () => this.form.config.investment_id === Number(item.id),
          () => {
            this.investmentSelect.clear(true);
            this.form.config.investment_id = null;
            this.investment_currency = null;
          },
        );
      },

      getDefaultAccountDetails(account_id) {
        if (!account_id) {
          return;
        }

        // Returned so callers can wait for the preset to settle before treating the form as loaded.
        return this.selectDataReady.then(() => {
          const account = this.selectData.accounts.find(
            (a) => a.id === Number(account_id),
          );
          if (!account) {
            return;
          }
          setSelected(
            this.accountSelect,
            { id: account.id, text: account.name },
            { silent: true },
          );

          return this.onAccountSelected(account.id);
        });
      },

      getDefaultInvestmentDetails(investment_id) {
        if (!investment_id) {
          return;
        }

        return this.selectDataReady.then(() => {
          const investment = this.selectData.investments.find(
            (i) => i.id === Number(investment_id),
          );
          if (!investment) {
            return;
          }
          setSelected(
            this.investmentSelect,
            {
              id: investment.id,
              text: investment.name,
              symbol: investment.symbol,
            },
            { silent: true },
          );

          return this.onInvestmentSelected(investment.id);
        });
      },

      // Hook of initializeTransaction(): the configuration (handle both saved transactions and AI drafts)
      copyTransactionDetails() {
        const config = this.transaction.config || {};
        ['quantity', 'price', 'commission', 'tax', 'dividend'].forEach(
          (field) => (this.form.config[field] = toFormAmount(config[field])),
        );
        this.form.config.account_id = config.account_id;
        this.form.config.investment_id = config.investment_id;

        // Not sent at all by this form, while the standard form sends null
        if (this.action === 'replace') {
          this.form.original_schedule_config.next_date = undefined;
        }
      },

      // The select is not v-model bound: the type only changes once the user accepted the data loss
      transactionTypeChanged(event) {
        const newType = event.target.value;
        const settings = this.transactionTypes.find((t) => t.value === newType);
        const lostFields = ['quantity', 'price', 'dividend'].filter(
          (field) =>
            !settings[field] &&
            ![null, undefined, ''].includes(this.form.config[field]),
        );

        const apply = () => {
          this.form.transaction_type = newType;
          lostFields.forEach((field) => (this.form.config[field] = null));
        };

        if (lostFields.length === 0) {
          apply();
          return;
        }

        confirmAction(
          __('Change the transaction type? Some data may be lost.'),
          { icon: 'warning', target: this.swalTargetSelector },
        ).then((result) => {
          if (result.isConfirmed) {
            apply();
          } else {
            event.target.value = this.form.transaction_type;
          }
        });
      },

      loadCallbackUrl(transactionId) {
        if (this.callback === 'returnToDashboard') {
          location.href = this.route('home');
          return;
        }

        if (this.callback === 'new') {
          location.href = this.route('transaction.create', {
            type: 'investment',
          });
          return;
        }

        if (this.callback === 'clone') {
          location.href = this.route('transaction.open', {
            transaction: transactionId,
            action: 'clone',
          });
          return;
        }

        if (this.callback === 'returnToPrimaryAccount') {
          location.href = this.route('account.history', {
            account: this.form.config.account_id,
          });
          return;
        }

        if (this.callback === 'returnToSecondaryAccount') {
          location.href = this.route('account.history', {
            account: this.form.config.account_id,
          });
          return;
        }

        // Default, return back
        if (document.referrer) {
          location.href = document.referrer;
        } else {
          history.back();
        }
      },

      // Hook of buildTemplateDraft()
      templateDraftDetails() {
        const config = this.form.config;

        return {
          config: this.compactDraftPart({
            account_id: this.draftId(config.account_id),
            investment_id: this.draftId(config.investment_id),
            quantity: this.draftDecimal(config.quantity),
            price: this.draftDecimal(config.price),
            commission: this.draftDecimal(config.commission),
            tax: this.draftDecimal(config.tax),
            dividend: this.draftDecimal(config.dividend),
          }),
        };
      },

      // Hook of onSubmit(): store the price of a new transaction, if enabled
      async successDetails(response, isNew) {
        return isNew
          ? {
              investmentPriceStoredResult: await this.storePriceIfEnabled(
                response.data.transaction,
              ),
            }
          : {};
      },

      // Clear the investment dropdown (used when resetting the form in modal context)
      clearInvestmentDropdown() {
        clearSelect(this.investmentSelect, { silent: true });
        this.form.config.investment_id = null;
        this.investment_currency = null;
      },

      async checkExistingPrice() {
        if (
          !this.form.config.investment_id ||
          !this.form.date ||
          !this.shouldShowStorePriceCheckbox
        ) {
          this.existingPriceForDate = null;
          return;
        }

        try {
          // Ensure date is properly formatted
          let dateString;
          if (this.form.date instanceof Date) {
            dateString = toIsoDateString(this.form.date);
          } else if (typeof this.form.date === 'string') {
            // If it's already a string, use it directly
            dateString = this.form.date;
          } else {
            // Fallback to today if date is invalid
            dateString = toIsoDateString(new Date());
          }

          const response = await window.axios.get(
            this.route('api.v1.investment-prices.check', {
              investment: this.form.config.investment_id,
            }),
            {
              params: {
                date: dateString,
              },
            },
          );

          if (response.data.exists) {
            // The API emits price as a decimal string (MoneyCast); toFormattedCurrency()
            // (used to display it below) requires a plain Number to format correctly.
            this.existingPriceForDate = Number(response.data.price);
            this.storePriceEnabled = false;
          } else {
            this.existingPriceForDate = null;
          }
        } catch (error) {
          console.error('Failed to check existing price:', error);
          this.existingPriceForDate = null;
        }
      },

      onPriceChange() {
        // Debounce price check
        if (this.priceCheckTimeout) {
          clearTimeout(this.priceCheckTimeout);
        }

        this.priceCheckTimeout = setTimeout(() => {
          this.checkExistingPrice();
        }, 500);
      },

      async storePriceIfEnabled(transaction) {
        if (!this.storePriceEnabled || !transaction.config.price) {
          return;
        }

        try {
          await window.axios.post(
            this.route('api.v1.investment-prices.store'),
            {
              investment_id: transaction.config.investment_id,
              date: transaction.date.split('T')[0], // At this point, date is in ISO format with time
              price: transaction.config.price,
            },
          );

          // Show success toast
          return 'success';
        } catch (error) {
          // If duplicate (422), show warning instead of error
          if (error.response && error.response.status === 422) {
            return 'skipped';
          } else {
            return 'error';
          }
        }
      },
      getCurrencySymbol,
      toFormattedCurrency,
    },
  };
</script>

<style scoped>
  /* Next to the properties the type is as narrow as its buttons, above them on smaller screens */
  @media (min-width: 1200px) {
    .type-card {
      flex: 0 0 15rem;
    }

    .properties-card {
      min-width: 0;
    }
  }
</style>
