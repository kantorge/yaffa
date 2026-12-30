<template>
  <FormModal
    :id="id"
    ref="formModal"
    :action="accountId === null ? 'new' : 'edit'"
    size="lg"
    :new-title="__('Add new account')"
    :edit-title="__('Edit account')"
    :form="form"
    @submit="onSubmit"
  >
    <div class="row mb-3">
      <label :for="`${id}-name`" class="form-label col-sm-3">
        {{ __('Name') }}
      </label>
      <div class="col-sm-9">
        <input
          :id="`${id}-name`"
          v-model="form.name"
          class="form-control"
          maxlength="255"
          type="text"
        />
        <HasError field="name" :form="form" />
      </div>
    </div>

    <div class="row mb-3">
      <div :id="`${id}-active-label`" class="form-label col-sm-3">
        {{ __('Status') }}
      </div>
      <div
        class="col-sm-9"
        role="group"
        :aria-labelledby="`${id}-active-label`"
      >
        <div class="form-check">
          <input
            :id="`${id}-active`"
            v-model="form.active"
            class="form-check-input"
            type="checkbox"
          />
          <label :for="`${id}-active`" class="form-check-label">
            {{ __('Active') }}
          </label>
        </div>
      </div>
    </div>

    <div class="row mb-3">
      <label :for="`${id}-opening_balance`" class="form-label col-sm-3">
        {{ __('Opening balance') }}
      </label>
      <div class="col-sm-9">
        <MathInput
          :id="`${id}-opening_balance`"
          v-model="form.config.opening_balance"
          class="form-control"
        />
        <HasError field="config.opening_balance" :form="form" />
      </div>
    </div>

    <div class="row mb-3">
      <label :for="`${id}-account_group_id`" class="form-label col-sm-3">
        {{ __('Account group') }}
      </label>
      <div class="col-sm-9">
        <select
          :id="`${id}-account_group_id`"
          v-model="form.config.account_group_id"
          class="form-select"
        >
          <option
            v-for="group in options.account_groups"
            :key="group.id"
            :value="group.id"
          >
            {{ group.name }}
          </option>
        </select>
        <HasError field="config.account_group_id" :form="form" />
      </div>
    </div>

    <div class="row mb-3">
      <label :for="`${id}-currency_id`" class="form-label col-sm-3">
        {{ __('Currency') }}
      </label>
      <div class="col-sm-9">
        <select
          :id="`${id}-currency_id`"
          v-model="form.config.currency_id"
          class="form-select"
        >
          <option
            v-for="currency in options.currencies"
            :key="currency.id"
            :value="currency.id"
          >
            {{ currency.name }}
          </option>
        </select>
        <HasError field="config.currency_id" :form="form" />
        <div
          v-if="
            account && form.config.currency_id !== account.config.currency_id
          "
          class="alert alert-warning mt-2 mb-0"
          role="alert"
        >
          {{
            __(
              'Changing the currency does not convert or recalculate any existing transactions on this account - they keep their current numeric value, now interpreted in the new currency.',
            )
          }}
        </div>
      </div>
    </div>

    <div class="row mb-3">
      <field-label
        class="form-label col-sm-3"
        :for="`${id}-alias`"
        :text="__('Import alias')"
        :help="
          __(
            'One name per line, used to recognize this account in imported files and documents. The last four digits of a card also work.',
          )
        "
      ></field-label>
      <div class="col-sm-9">
        <textarea
          :id="`${id}-alias`"
          v-model="form.alias"
          class="form-control"
          rows="3"
        ></textarea>
        <HasError field="alias" :form="form" />
      </div>
    </div>

    <div class="row mb-3">
      <label :for="`${id}-default_date_range`" class="form-label col-sm-3">
        {{ __('Default date range for transaction history') }}
      </label>
      <div class="col-sm-9">
        <select
          :id="`${id}-default_date_range`"
          v-model="form.config.default_date_range"
          class="form-select"
        >
          <option :value="null">{{ __('Inherit user setting') }}</option>
          <option value="none">{{ __("Don't load data by default") }}</option>
          <optgroup
            v-for="group in datePresets"
            :key="group.label"
            :label="__(group.label)"
          >
            <option
              v-for="option in group.options"
              :key="option.value"
              :value="option.value"
            >
              {{ __(option.label) }}
            </option>
          </optgroup>
        </select>
        <HasError field="config.default_date_range" :form="form" />
      </div>
    </div>

    <div class="row mb-3">
      <field-label
        class="form-label col-sm-3"
        :for="`${id}-preferred_file_import_profile_id`"
        :text="__('Default import profile')"
        :help="
          __(
            'This profile will be pre-selected when you import QIF or CSV transactions for this account.',
          )
        "
      ></field-label>
      <div class="col-sm-9">
        <select
          :id="`${id}-preferred_file_import_profile_id`"
          v-model="form.config.preferred_file_import_profile_id"
          class="form-select"
        >
          <option :value="null">{{ __('— None —') }}</option>
          <optgroup
            v-for="(profiles, fileType) in profilesByType"
            :key="fileType"
            :label="fileType.toUpperCase()"
          >
            <option
              v-for="profile in profiles"
              :key="profile.id"
              :value="profile.id"
            >
              {{ profile.name }}
            </option>
          </optgroup>
        </select>
        <HasError
          field="config.preferred_file_import_profile_id"
          :form="form"
        />
      </div>
    </div>

    <div class="row">
      <div :id="`${id}-cash_plan-label`" class="form-label col-sm-3">
        {{ __('Cash plan') }}
      </div>
      <div
        class="col-sm-9"
        role="group"
        :aria-labelledby="`${id}-cash_plan-label`"
      >
        <div class="form-check">
          <input
            :id="`${id}-cash_plan_included`"
            v-model="form.config.cash_plan_included"
            class="form-check-input"
            type="checkbox"
            :aria-describedby="`${id}-cash_plan_included-help`"
          />
          <label :for="`${id}-cash_plan_included`" class="form-check-label">
            {{ __('Review band and verdict in the cash plan') }}
          </label>
          <div :id="`${id}-cash_plan_included-help`" class="form-text mt-0">
            {{
              __(
                'When off, the account still appears in the cash plan, without a band or verdict, and is left out of its totals.',
              )
            }}
          </div>
        </div>
        <div class="form-check">
          <input
            :id="`${id}-cash_plan_credit_line`"
            v-model="form.config.cash_plan_credit_line"
            class="form-check-input"
            type="checkbox"
            :aria-describedby="`${id}-cash_plan_credit_line-help`"
          />
          <label :for="`${id}-cash_plan_credit_line`" class="form-check-label">
            {{ __('Credit line') }}
          </label>
          <div :id="`${id}-cash_plan_credit_line-help`" class="form-text mt-0">
            {{
              __(
                'Uses a single credit limit instead of a minimum and maximum. Ignored when the account is not reviewed.',
              )
            }}
          </div>
        </div>
        <!-- Read-only: the band is edited in the cash plan, next to its proposal -->
        <div v-if="account" class="mt-2" :data-testid="`${id}-band`">
          {{ bandText }}
          <a
            v-if="cashPlanLink"
            :href="route('reports.cash-plan')"
            class="ms-1"
            >{{ __('Edit in the cash plan') }}</a
          >
        </div>
        <div class="form-text">
          {{
            __('Changing either option clears the stored band or credit limit.')
          }}
        </div>
      </div>
    </div>
  </FormModal>
</template>

<script>
  import Decimal from 'decimal.js';
  import Form from 'vform';
  import { HasError } from 'vform/src/components/bootstrap5';

  import FieldLabel from '@/shared/ui/form/FieldLabel.vue';
  import FormModal from '@/shared/ui/FormModal.vue';
  import MathInput from '@/shared/ui/form/MathInput.vue';
  import { __, toFormattedCurrency } from '@/shared/lib/i18n';
  import { showErrorToast } from '@/shared/lib/toast';

  // The API sends all 10 stored decimals ("1000.0000000000")
  const plainDecimal = (value) => new Decimal(value).toFixed();

  /**
   * The add/edit form of an account, in a modal: show() adds a new account, show(id) edits one.
   */
  export default {
    name: 'AccountForm',

    components: { FieldLabel, FormModal, HasError, MathInput },

    props: {
      id: { type: String, default: 'accountFormModal' },
      // Off on the cash plan page itself
      cashPlanLink: { type: Boolean, default: true },
    },

    // saved: the account with its group and currency, and whether it is new
    emits: ['saved'],

    data() {
      return {
        form: new Form({
          config_type: 'account',
          name: '',
          active: true,
          alias: '',
          config: {
            opening_balance: '',
            account_group_id: null,
            currency_id: null,
            default_date_range: null,
            preferred_file_import_profile_id: null,
            cash_plan_included: true,
            cash_plan_credit_line: false,
          },
        }),
        // The account being edited, as loaded; null for a new one
        account: null,
        options: {
          account_groups: [],
          currencies: [],
          file_import_profiles: [],
        },
        datePresets: window.YAFFA.config.datePresets,
        // Bumped by every show(), so an older response is ignored
        requestId: 0,
      };
    },

    computed: {
      accountId() {
        return this.account?.id ?? null;
      },

      profilesByType() {
        const groups = {};
        for (const profile of this.options.file_import_profiles) {
          groups[profile.file_type] = groups[profile.file_type] || [];
          groups[profile.file_type].push(profile);
        }
        return groups;
      },

      bandText() {
        const config = this.account.config;
        // "Not reviewed" wins over the credit line flag
        const creditLine =
          config.cash_plan_included && config.cash_plan_credit_line;
        if (config.cash_band_min === null) {
          return creditLine ? __('No credit limit set') : __('No band set');
        }
        const money = (value) =>
          toFormattedCurrency(
            value,
            window.YAFFA.userSettings.locale,
            config.currency,
          );
        // A credit line's band is [-limit, 0]
        return creditLine
          ? __('Credit limit :limit', { limit: money(-config.cash_band_min) })
          : `${__('Band')}: ${money(config.cash_band_min)} – ${money(config.cash_band_max)}`;
      },
    },

    methods: {
      __,

      route: (...args) => window.route(...args),

      // The modal opens only once everything has loaded, so it is never half-filled
      async show(accountId = null) {
        const requestId = ++this.requestId;
        try {
          const [options, account] = await Promise.all([
            window.axios.get(window.route('api.v1.accounts.form-options')),
            accountId === null
              ? null
              : window.axios.get(
                  window.route('api.v1.accounts.show', {
                    accountEntity: accountId,
                  }),
                ),
          ]);
          if (requestId !== this.requestId) {
            return;
          }

          this.options = options.data;
          if (
            !this.options.account_groups.length ||
            !this.options.currencies.length
          ) {
            // Redirects to the form of what is missing, with an explanation
            window.location.href = window.route('account-entity.create', {
              type: 'account',
            });
            return;
          }

          this.fill(account?.data ?? null);
          this.$refs.formModal.show();
        } catch (error) {
          if (requestId === this.requestId) {
            console.error('Error loading account:', error);
            showErrorToast(__('Could not load the account data'));
          }
        }
      },

      fill(account) {
        const config = account?.config;
        this.account = account;
        this.form.errors.clear();
        this.form.name = account?.name ?? '';
        this.form.active = Boolean(account?.active ?? true);
        this.form.alias = account?.alias ?? '';
        this.form.config = {
          opening_balance: config ? plainDecimal(config.opening_balance) : '',
          account_group_id:
            config?.account_group_id ?? this.options.account_groups[0].id,
          currency_id: config?.currency_id ?? this.options.currencies[0].id,
          default_date_range: config?.default_date_range ?? null,
          preferred_file_import_profile_id:
            config?.preferred_file_import_profile_id ?? null,
          cash_plan_included: config?.cash_plan_included ?? true,
          cash_plan_credit_line: config?.cash_plan_credit_line ?? false,
        };
        // The baseline of FormModal's check for unsaved changes
        this.form.originalData = JSON.parse(JSON.stringify(this.form.data()));
      },

      onSubmit() {
        const isNew = this.accountId === null;
        const request = isNew
          ? this.form.post(window.route('api.v1.accounts.store'))
          : this.form.patch(
              window.route('api.v1.accounts.update', {
                accountEntity: this.accountId,
              }),
            );

        return request.then(
          ({ data }) => {
            this.$refs.formModal.hide();
            this.$emit('saved', data, isNew);
          },
          // The form shows the errors of a response, but not a failed connection
          (error) => {
            if (!error.response) {
              showErrorToast(error.message);
            }
          },
        );
      },
    },
  };
</script>
