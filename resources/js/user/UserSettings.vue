<template>
  <div id="userSettingsForm" class="card">
    <form
      accept-charset="UTF-8"
      autocomplete="off"
      @submit.prevent="onSubmit"
      @keydown="form.onKeydown($event)"
    >
      <div class="card-header">
        <div class="card-title">
          {{ __('Application settings and behavior') }}
        </div>
      </div>
      <div class="card-body">
        <div class="row">
          <field-label
            for="language"
            class="col-form-label col-sm-6"
            :text="__('Language')"
            :help="__('Controls the language used in YAFFA.')"
          ></field-label>
          <div class="col-sm-6">
            <select
              id="language"
              v-model="form.language"
              aria-describedby="language-help"
              class="form-select"
              name="language"
            >
              <option
                v-for="(language, code) in languages"
                :key="code"
                :value="code"
              >
                {{ language }}
              </option>
            </select>
            <HasError field="language" :form="form" />
          </div>
        </div>
        <div class="row">
          <field-label
            for="locale"
            class="col-form-label col-sm-6"
            :text="__('Locale')"
            :help="__('Controls how numbers, dates, currencies are formatted.')"
          ></field-label>
          <div class="col-sm-6">
            <select
              id="locale"
              v-model="form.locale"
              aria-describedby="locale-help"
              class="form-select"
              name="locale"
            >
              <option
                v-for="(locale, code) in locales"
                :key="code"
                :value="code"
              >
                {{ locale }}
              </option>
            </select>
            <HasError field="locale" :form="form" />
          </div>
        </div>
        <div class="row">
          <field-label
            for="start_date"
            class="col-form-label col-sm-6"
            :text="__('Start date for YAFFA')"
            :help="
              __(
                'The earliest date YAFFA uses to retrieve currency exchange rates and investment prices. You can record transactions to earlier dates, if needed.',
              )
            "
          ></field-label>
          <div class="col-sm-6">
            <input
              id="start_date"
              v-model="startDateInput"
              aria-describedby="start_date-help"
              type="date"
              max="9999-12-31"
              class="form-control"
              required
            />
            <HasError field="start_date" :form="form" />
          </div>
        </div>
        <div class="row">
          <field-label
            for="end_date"
            class="col-form-label col-sm-6"
            :text="__('End date for YAFFA')"
            :help="__('How far ahead YAFFA calculates forecasts.')"
          ></field-label>
          <div class="col-sm-6">
            <input
              id="end_date"
              v-model="endDateInput"
              aria-describedby="end_date-help"
              type="date"
              max="9999-12-31"
              class="form-control"
              required
            />
            <HasError field="end_date" :form="form" />
          </div>
        </div>
        <div class="row">
          <field-label
            for="account_details_date_range"
            class="col-form-label col-sm-6"
            :text="__('Default date range for transaction history')"
            :help="
              __(
                'The default date range to load transactions from when opening account, payee or category details. This can be changed on the fly in the details view.',
              )
            "
          ></field-label>
          <div class="col-sm-6">
            <select
              id="account_details_date_range"
              v-model="form.account_details_date_range"
              aria-describedby="account_details_date_range-help"
              class="form-select"
              name="account_details_date_range"
            >
              <option value="none">
                {{ __("Don't load data by default") }}
              </option>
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
            <HasError field="account_details_date_range" :form="form" />
          </div>
        </div>
        <div class="row">
          <field-label
            for="auto_merge_standard_transaction_items"
            class="col-form-label col-sm-6"
            :text="__('Auto-merge transaction items')"
            :help="
              __(
                'When enabled, YAFFA automatically merges transaction items that share the same category and tags (or no tags) and have no comment into a single item, summing their amounts.',
              )
            "
          ></field-label>
          <div class="col-sm-6">
            <div class="form-check form-switch col-form-label">
              <input
                id="auto_merge_standard_transaction_items"
                v-model="form.auto_merge_standard_transaction_items"
                class="form-check-input"
                type="checkbox"
                name="auto_merge_standard_transaction_items"
                aria-describedby="auto_merge_standard_transaction_items-help"
              />
            </div>
            <HasError
              field="auto_merge_standard_transaction_items"
              :form="form"
            />
          </div>
        </div>
        <div class="row">
          <label for="recharge_start_date" class="col-form-label col-sm-3">
            {{ __('Recharge tracking start date') }}
          </label>
          <div class="col-sm-9">
            <div class="input-group">
              <input
                id="recharge_start_date"
                v-model="rechargeStartDateInput"
                class="form-control"
                type="date"
                name="recharge_start_date"
                data-testid="user-settings-recharge-start-date"
              />
              <span
                class="input-group-text btn btn-outline-input-info"
                data-coreui-toggle="tooltip"
                data-coreui-placement="top"
                :title="
                  __(
                    'Recharge activity before this date is hidden from the recharge reports. Leave empty to show everything.',
                  )
                "
              >
                <i class="fa fa-info-circle"></i>
              </span>
            </div>
            <HasError field="recharge_start_date" :form="form" />
          </div>
        </div>
      </div>
      <div class="card-footer">
        <SubmitButton class="btn btn-primary" :form="form">
          {{ __('Save') }}
        </SubmitButton>
      </div>
    </form>
  </div>
</template>
<script setup>
  defineProps({
    languages: {
      type: Object,
      default: window.languages,
    },
    locales: {
      type: Object,
      default: window.locales,
    },
    datePresets: {
      type: Object,
      default: window.YAFFA.config.datePresets,
    },
  });
</script>
<script>
  import { __ } from '@/shared/lib/i18n';
  import { toDateInputValue } from '@/shared/lib/helpers';
  import FieldLabel from '@/shared/ui/form/FieldLabel.vue';
  import * as toastHelpers from '@/shared/lib/toast';
  import Form from 'vform';
  import {
    Button as SubmitButton,
    HasError,
  } from 'vform/src/components/bootstrap5';

  export default {
    name: 'UserSettings',
    components: {
      SubmitButton,
      HasError,
      FieldLabel,
    },
    data: () => ({
      form: new Form({
        language: window.YAFFA.userSettings.language,
        locale: window.YAFFA.userSettings.locale,
        end_date: window.YAFFA.userSettings.end_date,
        start_date: window.YAFFA.userSettings.start_date,
        account_details_date_range:
          window.YAFFA.userSettings.account_details_date_range || 'none',
        auto_merge_standard_transaction_items:
          window.YAFFA.userSettings.auto_merge_standard_transaction_items ||
          false,
        recharge_start_date:
          window.YAFFA.userSettings.recharge_start_date || null,
      }),
    }),
    computed: {
      startDateInput: {
        get() {
          return toDateInputValue(this.form.start_date);
        },
        set(value) {
          this.form.start_date = value || null;
        },
      },
      rechargeStartDateInput: {
        get() {
          return this.form.recharge_start_date || '';
        },
        set(value) {
          this.form.recharge_start_date = value || null;
        },
      },
      endDateInput: {
        get() {
          return toDateInputValue(this.form.end_date);
        },
        set(value) {
          this.form.end_date = value || null;
        },
      },
    },
    methods: {
      onSubmit: function () {
        let _vue = this;
        this.form.busy = true;

        // Send the form data to the server via the API route
        this.form
          .patch(this.route('api.v1.users.me.settings'), this.form)
          .then((response) => {
            if (response.status === 200) {
              // Update the global YAFFA object with the new settings
              window.YAFFA.userSettings.language = response.data.data.language;
              window.YAFFA.userSettings.locale = response.data.data.locale;
              window.YAFFA.userSettings.start_date =
                response.data.data.start_date;
              window.YAFFA.userSettings.end_date = response.data.data.end_date;
              window.YAFFA.userSettings.account_details_date_range =
                response.data.data.account_details_date_range;
              window.YAFFA.userSettings.auto_merge_standard_transaction_items =
                response.data.data.auto_merge_standard_transaction_items;
              window.YAFFA.userSettings.recharge_start_date =
                response.data.data.recharge_start_date;

              // Emit a custom event to global scope about the result
              toastHelpers.showSuccessToast(__('User settings updated'));

              // If the cached data is recalculated, emit an additional event
              response.data.warnings.forEach((warning) => {
                toastHelpers.showWarningToast(warning);
              });
            }
          })
          .catch((error) => {
            if (error.response.status === 422) {
              toastHelpers.showErrorToast(
                __('Validation failed. Please check the form for errors.'),
              );
            } else {
              console.error(error);
              toastHelpers.showErrorToast(
                __('An error occurred. Please try again later.'),
              );
            }
          })
          .finally(() => {
            _vue.form.busy = false;
          });
      },
      __,
    },
  };
</script>

<style scoped>
  form div.row:not(:last-child) {
    /* Apply mb-3 margin only to rows except the last one */
    margin-bottom: 1rem !important;
  }
</style>
