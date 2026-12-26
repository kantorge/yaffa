<template>
  <div id="transactionFormStandard" :data-loaded="formLoaded">
    <AlertErrors
      :form="form"
      message="There were some problems with your input."
    />

    <payee-form
      v-if="!fromModal"
      id="newPayeeModal"
      action="new"
      :payee="{}"
      :simplified="true"
      @payee-selected="setPayee"
    ></payee-form>

    <form accept-charset="UTF-8" autocomplete="off" @submit.prevent="onSubmit">
      <template-fields
        v-if="isTemplate"
        v-model:name="templateName"
        v-model:is-featured="templateIsFeatured"
        :notices="templateInfo?.notices || []"
        :errors="form.errors"
      ></template-fields>
      <div class="row">
        <div class="col-md-4 d-flex">
          <div class="card mb-3 w-100">
            <div class="card-header d-flex justify-content-between">
              <div class="card-title">
                {{ __('Settings') }}
                <info-popover
                  :content="
                    __(
                      'These settings cannot be changed after saving the transaction.',
                    )
                  "
                  :subject="__('Settings')"
                ></info-popover>
              </div>
            </div>
            <div class="card-body">
              <div class="d-flex flex-wrap gap-2">
                <div class="btn-group flex-grow-1">
                  <button
                    class="btn btn-field"
                    :class="transactionTypeBaseClass('withdrawal')"
                    :disabled="!isBaseSettingsEditsAllowed"
                    dusk="transaction-type-withdrawal"
                    type="button"
                    value="withdrawal"
                    :title="__('Withdraw')"
                    :aria-label="__('Withdraw')"
                    @click="changeTransactionType"
                  >
                    <span class="fa fa-circle-minus text-danger"></span>
                    <span class="d-none d-xl-block">{{ __('Withdraw') }}</span>
                  </button>
                  <button
                    class="btn btn-field"
                    :class="transactionTypeBaseClass('deposit')"
                    :disabled="!isBaseSettingsEditsAllowed"
                    dusk="transaction-type-deposit"
                    type="button"
                    value="deposit"
                    :title="__('Deposit')"
                    :aria-label="__('Deposit')"
                    @click="changeTransactionType"
                  >
                    <span class="fa fa-circle-plus text-success"></span>
                    <span class="d-none d-xl-block">{{ __('Deposit') }}</span>
                  </button>
                  <button
                    class="btn btn-field"
                    :class="transactionTypeBaseClass('transfer')"
                    :disabled="!isBaseSettingsEditsAllowed"
                    dusk="transaction-type-transfer"
                    type="button"
                    value="transfer"
                    :title="__('Transfer')"
                    :aria-label="__('Transfer')"
                    @click="changeTransactionType"
                  >
                    <span class="fa fa-exchange-alt"></span>
                    <span class="d-none d-xl-block">{{ __('Transfer') }}</span>
                  </button>
                </div>
                <div v-if="!simplified" class="d-flex flex-grow-1">
                  <input
                    id="checkbox-standard-transaction-schedule"
                    v-model="form.schedule"
                    class="btn-check"
                    :disabled="form.reconciled || !isBaseSettingsEditsAllowed"
                    type="checkbox"
                    autocomplete="off"
                    value="1"
                  />
                  <label
                    class="btn btn-outline-primary btn-field w-100"
                    dusk="checkbox-transaction-schedule"
                    for="checkbox-standard-transaction-schedule"
                    :title="
                      action === 'replace'
                        ? __(
                            'You cannot change schedule settings for this type of action',
                          )
                        : __('Scheduled')
                    "
                    :aria-label="__('Scheduled')"
                    :data-bs-toggle="action === 'replace' ? 'tooltip' : ''"
                  >
                    <span class="fa-solid fa-arrows-rotate"></span>
                    <span class="d-none d-xl-block">{{ __('Scheduled') }}</span>
                  </label>
                </div>
              </div>
            </div>
          </div>
        </div>
        <div class="col-md-8 d-flex">
          <div class="card mb-3 w-100">
            <div class="card-header">
              <div class="card-title">
                {{ __('Properties') }}
              </div>
            </div>
            <div class="card-body">
              <div class="row">
                <div
                  v-if="!isTemplate"
                  class="col-auto d-flex mb-3 mb-sm-0 mb-md-3 mb-lg-0"
                >
                  <input
                    id="checkbox-standard-transaction-reconciled"
                    v-model="form.reconciled"
                    class="btn-check"
                    :disabled="form.schedule"
                    type="checkbox"
                    autocomplete="off"
                    value="1"
                  />
                  <label
                    class="btn btn-outline-success btn-field"
                    for="checkbox-standard-transaction-reconciled"
                  >
                    <span class="fa fa-check"></span>
                    {{ __('Reconciled') }}
                  </label>
                </div>
                <div
                  v-if="!isTemplate"
                  :class="[
                    action === 'enter'
                      ? 'col col-sm-2 col-md-4 col-lg-2'
                      : 'col col-sm-4 col-md col-lg-4',
                    'mb-3 mb-sm-0 mb-md-3 mb-lg-0',
                    {
                      'has-error': form.errors.has('date'),
                    },
                  ]"
                >
                  <label class="form-label" for="standard-date">
                    {{ __('Date') }}
                    <small v-if="form.schedule" class="text-muted fw-normal">
                      {{ __('Set by the schedule') }}
                    </small>
                  </label>
                  <input
                    id="standard-date"
                    v-model="dateInput"
                    type="date"
                    max="9999-12-31"
                    class="form-control"
                    :disabled="form.schedule"
                  />
                </div>
                <div
                  v-if="action === 'enter'"
                  class="col-12 col-sm-2 col-md-4 col-lg-2 mb-3 mb-sm-0 mb-md-3 mb-lg-0"
                >
                  <catch-up-schedule-option
                    id="checkbox-standard-catch-up-schedule"
                    v-model="form.catch_up_schedule"
                    :may-close="catchUpMayCloseSchedule"
                  ></catch-up-schedule-option>
                </div>
                <div
                  class="col-12 col-sm col-md-12 col-lg mb-0"
                  :class="form.errors.has('comment') ? 'has-error' : ''"
                >
                  <label for="standard-comment" class="form-label">
                    {{ __('Comment') }}
                  </label>
                  <input
                    id="standard-comment"
                    v-model="form.comment"
                    class="form-control"
                    maxlength="255"
                    type="text"
                  />
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="row">
        <div class="col-12">
          <transaction-schedule
            v-if="form.schedule"
            key="current"
            :is-schedule="form.schedule"
            :schedule="form.schedule_config"
            :form="form"
            @update:schedule="Object.assign(form.schedule_config, $event)"
          ></transaction-schedule>
        </div>
        <div class="col-12">
          <transaction-schedule
            v-if="form.schedule && action === 'replace'"
            ref="scheduleOriginal"
            key="original"
            :with-checkbox="true"
            :title="__('Update base schedule')"
            :allow-customization="false"
            :is-schedule="form.schedule"
            :schedule="form.original_schedule_config"
            :form="form"
            field-prefix="original_schedule_config"
            @update:schedule="
              Object.assign(form.original_schedule_config, $event)
            "
          ></transaction-schedule>
        </div>
      </div>
      <div class="row">
        <div class="col-md-4">
          <div class="card mb-3">
            <div class="card-header">
              <div class="card-title">
                {{ __('Details') }}
              </div>
            </div>
            <div class="card-body">
              <div v-if="selectDataError" class="alert alert-danger mb-3">
                {{
                  __(
                    'Could not load the account, payee, category and tag lists.',
                  )
                }}
                <button
                  type="button"
                  class="btn btn-sm btn-outline-danger ms-2"
                  @click="retrySelectData"
                >
                  {{ __('Retry') }}
                </button>
              </div>
              <div class="row mb-3">
                <div
                  class="col-12 mb-3"
                  :class="
                    form.errors.has('config.account_from_id') ? 'has-error' : ''
                  "
                >
                  <span class="form-label block-label">
                    {{ accountFromFieldLabel }}
                  </span>
                  <div id="account_from_container" class="input-group">
                    <select id="account_from" class="form-select"></select>
                    <button
                      v-if="form.transaction_type === 'deposit' && !fromModal"
                      class="btn btn-success"
                      :title="__('Add new payee')"
                      type="button"
                      data-coreui-toggle="modal"
                      data-coreui-target="#newPayeeModal"
                    >
                      <span class="fa fa-fw fa-plus"></span>
                    </button>
                  </div>
                </div>
                <div
                  class="col-12"
                  :class="
                    form.errors.has('config.account_to_id') ? 'has-error' : ''
                  "
                >
                  <span class="form-label block-label">
                    {{ accountToFieldLabel }}
                  </span>
                  <div id="account_to_container" class="input-group">
                    <select id="account_to" class="form-select"></select>
                    <button
                      v-if="
                        form.transaction_type === 'withdrawal' && !fromModal
                      "
                      class="btn btn-success"
                      :title="__('Add new payee')"
                      type="button"
                      data-coreui-toggle="modal"
                      data-coreui-target="#newPayeeModal"
                    >
                      <span class="fa fa-fw fa-plus"></span>
                    </button>
                  </div>
                </div>
                <div v-if="reactivated.length > 0" class="col-12 mt-2">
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
              <div class="row mb-3">
                <div
                  class="col-4"
                  :class="
                    form.errors.has('config.amount_from') ? 'has-error' : ''
                  "
                >
                  <label for="transaction_amount_from" class="form-label">
                    {{ ammountFromFieldLabel }}
                    <span
                      v-if="ammountFromCurrencyLabel"
                      dusk="label-amountFrom-currency"
                    >
                      ({{ ammountFromCurrencyLabel }})
                    </span>
                  </label>
                  <MathInput
                    id="transaction_amount_from"
                    v-model="form.config.amount_from"
                    class="form-control"
                  ></MathInput>
                </div>
                <div
                  v-show="exchangeRatePresent"
                  class="col-4"
                  dusk="label-transaction-exchange-rate"
                >
                  <span class="block-label">
                    {{ __('Exchange rate') }}
                  </span>
                  {{ exchangeRate }}
                </div>
                <div
                  v-show="exchangeRatePresent"
                  class="col-4"
                  :class="
                    form.errors.has('config.amount_to') ? 'has-error' : ''
                  "
                >
                  <label for="transaction_amount_to" class="form-label">
                    {{ __('Amount to') }}
                    <span
                      v-if="to.account_currency"
                      dusk="label-amountTo-currency"
                    >
                      ({{
                        getCurrencySymbol(locale, to.account_currency.iso_code)
                      }})
                    </span>
                  </label>
                  <MathInput
                    id="transaction_amount_to"
                    v-model="form.config.amount_to"
                    class="form-control"
                  ></MathInput>
                </div>
              </div>
            </div>
          </div>
          <div
            v-if="!transactionTypeIsTransfer"
            class="card mb-3"
            dusk="transaction-validation"
          >
            <div class="card-header">
              <div class="card-title">
                {{ __('Validation') }}
              </div>
            </div>
            <div class="card-body">
              <div class="d-flex justify-content-between fw-bold">
                <span>{{ __('Total amount') }}</span>
                <span>{{ formatAmount(allocation.total) }}</span>
              </div>
              <div
                class="progress my-2"
                role="progressbar"
                :aria-label="__('Total allocated')"
                aria-valuemin="0"
                aria-valuemax="100"
                :aria-valuenow="Math.round(allocation.allocatedPercent)"
                :aria-valuetext="formatAmount(allocatedAmount)"
              >
                <div
                  class="progress-bar bg-success"
                  :style="{ width: `${allocation.allocatedPercent}%` }"
                ></div>
                <div
                  v-if="allocation.excess > 0"
                  class="progress-bar progress-bar-striped bg-danger"
                  :style="{ width: `${allocation.excessPercent}%` }"
                ></div>
                <div
                  v-else-if="payeeCategory.id && allocation.total > 0"
                  class="progress-bar bg-info"
                  :style="{ width: `${100 - allocation.allocatedPercent}%` }"
                ></div>
              </div>
              <div class="d-flex justify-content-between small">
                <span>
                  <span class="allocation-swatch bg-success"></span>
                  {{ __('Total allocated') }}
                </span>
                <span>{{ formatAmount(allocatedAmount) }}</span>
              </div>
              <div role="status" dusk="allocation-remainder">
                <div
                  v-if="allocation.excess > 0"
                  class="d-flex justify-content-between small fw-bold text-danger"
                >
                  <span>
                    <i
                      class="fa fa-triangle-exclamation me-1"
                      aria-hidden="true"
                    ></i>
                    {{ __('Allocated more than the total') }}
                  </span>
                  <span>{{ formatAmount(allocation.excess) }}</span>
                </div>
                <div v-else class="d-flex justify-content-between small">
                  <span v-if="payeeCategory.id">
                    <span class="allocation-swatch bg-info"></span>
                    {{ __('Remaining amount to') }}
                    {{ payeeCategory.text }}
                  </span>
                  <span v-else>
                    <span class="allocation-swatch border"></span>
                    {{ __('Not allocated') }}
                  </span>
                  <span>{{ formatAmount(allocation.remaining) }}</span>
                </div>
              </div>
              <div
                v-if="isDuplicateCheckable"
                class="d-flex justify-content-between align-items-baseline gap-3 mt-3"
              >
                <span class="fw-bold">{{ __('Duplicate check') }}</span>
                <span
                  class="small text-end"
                  role="status"
                  dusk="duplicate-check-status"
                  :data-status="duplicateCheckStatus"
                >
                  <template v-if="duplicateCheckStatus === 'checking'">
                    <i
                      class="fa fa-spinner fa-spin me-1"
                      aria-hidden="true"
                    ></i>
                    {{ __('Checking for duplicates...') }}
                  </template>
                  <template v-else-if="duplicateCheckStatus === 'failed'">
                    {{ __('Unavailable') }}
                  </template>
                  <template v-else-if="duplicateCheckStatus === 'incomplete'">
                    {{
                      __('Waiting for: :fields', {
                        fields: duplicateCheckMissingFields.join(', '),
                      })
                    }}
                  </template>
                  <button
                    v-else-if="hasDuplicateMatches"
                    type="button"
                    class="btn btn-link btn-sm p-0 d-inline-flex align-items-center"
                    @click="showDuplicateWarning"
                  >
                    <i
                      class="fa fa-triangle-exclamation text-warning me-1"
                      aria-hidden="true"
                    ></i>
                    {{ __('Possible duplicate found') }}
                  </button>
                  <template v-else>
                    <i
                      class="fa fa-check text-success me-1"
                      aria-hidden="true"
                    ></i>
                    {{ __('No duplicates found') }}
                  </template>
                </span>
              </div>
            </div>
          </div>
        </div>
        <div class="col-md-8">
          <!-- AI recommendations and related documents/transactions -->
          <div
            v-if="showAiBanner || hasDuplicateMatches"
            ref="duplicateWarning"
            tabindex="-1"
            class="alert mb-3"
            :class="
              hasDuplicateMatches
                ? 'alert-warning'
                : 'alert-primary alert-dismissible'
            "
            role="alert"
            :dusk="hasDuplicateMatches ? 'duplicate-warning' : null"
          >
            <button
              v-if="!hasDuplicateMatches"
              type="button"
              class="btn-close"
              :aria-label="__('Close')"
              @click="aiBannerDismissed = true"
            ></button>
            <div v-if="showAiBanner">
              <h6 class="alert-heading mb-2">
                ✨ {{ __('AI-Assisted Transaction') }}
              </h6>
              <p class="mb-1 small">
                {{
                  __(
                    'Review the suggested categories below. Items show the extracted description and AI recommendations with confidence scoring.',
                  )
                }}
              </p>
            </div>
            <div v-if="hasDuplicateMatches" :class="{ 'mt-3': showAiBanner }">
              <h6 class="alert-heading">
                <i class="fa fa-triangle-exclamation me-1"></i>
                {{
                  duplicateMatches.transactions.length
                    ? __('This purchase may already be recorded')
                    : __('Another document may describe this purchase')
                }}
              </h6>
              <p class="small mb-2">
                {{
                  __(
                    'Repeated purchases are normal, so you can still save this transaction.',
                  )
                }}
              </p>
              <ul
                v-if="duplicateMatches.transactions.length"
                class="small mb-2"
              >
                <li
                  v-for="match in duplicateMatches.transactions"
                  :key="match.id"
                >
                  {{ __('Transaction on :date', { date: match.date }) }}
                  <a :href="match.url" target="_blank" rel="noopener">
                    #{{ match.id }}
                  </a>
                </li>
              </ul>
              <div
                v-for="document in duplicateMatches.documents"
                :key="document.id"
                class="form-check small"
              >
                <input
                  :id="'close-ai-document-' + document.id"
                  class="form-check-input"
                  type="checkbox"
                  :checked="form.close_ai_document_id === document.id"
                  :disabled="!canCloseDocuments"
                  @change="
                    toggleCloseDocument(document.id, $event.target.checked)
                  "
                />
                <label
                  class="form-check-label"
                  :for="'close-ai-document-' + document.id"
                >
                  {{ __('Document:') }}
                  <a :href="document.url" target="_blank" rel="noopener">
                    {{ document.title }}
                  </a>
                  <span v-if="canCloseDocuments">
                    — {{ __('close this document when saving') }}
                  </span>
                </label>
              </div>
            </div>
          </div>

          <transaction-item-container
            :transaction-items="form.items"
            :currency-symbol="ammountFromCurrencyLabel"
            :payee="payeeId"
            :transaction-type="form.transaction_type"
            :amount-from="form.config.amount_from"
            :amount-precision="amountPrecision"
            :default-category-id="payeeCategory.id"
            :remaining-amount="
              remainingAmountNotAllocated || remainingAmountToPayeeDefault || 0
            "
            :enabled="!transactionTypeIsTransfer"
            :swal-target-selector="swalTargetSelector"
            @add-transaction-item="addTransactionItem"
            @remove-transaction-item="removeTransactionItem"
            @update-transaction-item="updateTransactionItem"
            @replace-transaction-items="replaceTransactionItems"
          ></transaction-item-container>
        </div>
      </div>

      <div class="card mb-3">
        <div class="card-body">
          <div class="row justify-content-end">
            <div
              v-if="!fromModal && !isTemplate"
              class="d-none d-lg-block col-lg-12 col-xl-9 mb-3 mb-lg-3 mb-xl-0"
              dusk="action-after-save-desktop-button-group"
            >
              <span class="form-label block-label">
                {{ __('Action after saving') }}
              </span>
              <div
                class="btn-group"
                role="group"
                aria-label="{{ __('Action after saving') }}"
              >
                <button
                  v-for="item in activeCallbackOptions"
                  :key="item.id"
                  class="btn btn-outline-primary"
                  :class="{ active: callback === item.value }"
                  type="button"
                  :value="item.value"
                  @click="callback = $event.currentTarget.getAttribute('value')"
                >
                  {{ item.label }}
                </button>
              </div>
            </div>
            <div
              v-if="!fromModal && !isTemplate"
              class="col-12 col-sm-8 d-block d-lg-none mb-3 mb-sm-0"
            >
              <label class="form-label" for="callback-selector-mobile-standard">
                {{ __('Action after saving') }}
              </label>
              <select
                id="callback-selector-mobile-standard"
                v-model="callback"
                class="form-select"
              >
                <option
                  v-for="item in activeCallbackOptions"
                  :key="item.id"
                  :value="item.value"
                >
                  {{ item.label }}
                </option>
              </select>
            </div>
            <div
              class="col-12 col-sm-4 col-lg-12 col-xl-3 text-end align-self-end"
            >
              <button
                class="btn btn btn-secondary"
                type="button"
                @click="onCancel"
              >
                {{ __('Cancel') }}
              </button>
              <SubmitButton
                id="transactionFormStandard-Save"
                class="btn btn-primary ms-2"
                :disabled="form.busy"
                :form="form"
              >
                <span v-show="!form.busy" class="fa fa-save me-1"></span>
                {{ __('Save') }}
              </SubmitButton>
            </div>
          </div>
        </div>
      </div>
    </form>
  </div>
</template>

<script>
  import CatchUpScheduleOption from './CatchUpScheduleOption.vue';
  import { RRule } from 'rrule';
  import {
    processTransaction,
    initializeBootstrapTooltips,
    parseIsoDate,
    byDayToRRuleWeekday,
    toDateInputValue,
    toIsoDateString,
    toRRuleDate,
  } from '@/shared/lib/helpers';
  import {
    __,
    getCurrencyDecimals,
    getCurrencySymbol,
    toFormattedCurrency,
  } from '@/shared/lib/i18n';
  import { markRaw } from 'vue';
  import {
    createLocalSelect,
    lockSelect,
    unlockSelect,
    setSelected,
  } from '@/shared/lib/tom-select';
  import {
    applySavedTransaction,
    loadSelectData,
    rankByUsage,
    searchEntities,
    standardUsage,
    upsertEntity,
  } from '@/shared/lib/select-data';
  import * as toastHelpers from '@/shared/lib/toast';

  import { confirmAction } from '@/shared/lib/confirm';

  import Decimal from 'decimal.js';
  import InfoPopover from '@/shared/ui/InfoPopover.vue';
  import MathInput from '@/shared/ui/form/MathInput.vue';

  import Form from 'vform';
  import templateForm from '@/transaction-templates/templateForm';
  import TemplateFields from '@/transaction-templates/components/TemplateFields.vue';
  import {
    Button as SubmitButton,
    AlertErrors,
  } from 'vform/src/components/bootstrap5';

  import TransactionItemContainer from './TransactionItemContainer.vue';
  import TransactionSchedule from './TransactionSchedule.vue';

  import PayeeForm from '@/payee/components/PayeeForm.vue';

  export default {
    components: {
      CatchUpScheduleOption,
      InfoPopover,
      TemplateFields,
      TransactionItemContainer,
      TransactionSchedule,
      PayeeForm,
      SubmitButton,
      AlertErrors,
      MathInput,
    },

    mixins: [templateForm],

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
        // - notification behavior
        // - availability of new payee button
        // - availability of callback options
        type: Boolean,
        default: false,
      },
      sourceId: {
        type: Number,
        default: null,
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

      // True once the presets have settled and the isDirty() baseline is taken (see markFormClean())
      data.formLoaded = false;

      // Storing all data and references about source account or payee
      // Set as withdrawal by default
      data.from = {
        account_currency: null,
      };

      // Storing all data and references about target account or payee
      // Set as withdrawal by default
      data.to = {
        account_currency: null,
      };

      // Additional data about payee, if present
      data.payeeCategory = {
        id: null,
        text: null,
      };

      // Main form data
      data.form = new Form({
        transaction_type: 'withdrawal',
        config_type: 'standard',
        date: toIsoDateString(),
        comment: null,
        schedule: false,
        reconciled: false,
        catch_up_schedule: false,
        config: {},
        items: [],
        schedule_config: {
          frequency: 'DAILY',
          interval: 1,
        },
        remaining_payee_default_amount: 0,
        remaining_payee_default_category_id: null,
        ai_document_id: null,
        transaction_template_id: null,
        close_ai_document_id: null,
      });

      // Recorded transactions and open documents matching the purchase being entered
      data.duplicateMatches = { transactions: [], documents: [] };
      data.aiBannerDismissed = false;
      // incomplete | checking | done | failed
      data.duplicateCheckStatus = 'incomplete';
      data.duplicateCheckTimer = null;
      data.duplicateCheckRequestId = 0;

      // Id counter for items
      data.itemCounter = 0;

      // Finalizing an AI document: default to returning to the document list
      data.callback =
        this.action === 'finalize' && this.aiDocumentId !== null
          ? 'returnToAiDocuments'
          : this.initialCallback;

      // Various callback options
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
          value: 'returnToSecondaryAccount',
          label: __('callback.returnToSecondaryAccount'),
          enabled: false,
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

      // Entities the user reactivated from the dropdown for this transaction, and whether to restore them on save
      data.reactivated = [];
      data.deactivateAfterSave = true;
      data.selectDataError = false;

      // Some other settings
      data.locale = window.YAFFA.userSettings.locale;
      data.initializingTransaction = false;

      return data;
    },

    computed: {
      // Templates, schedules and transfers are never checked for duplicates
      isDuplicateCheckable() {
        return (
          !this.isTemplate &&
          !this.form.schedule &&
          ['withdrawal', 'deposit'].includes(this.form.transaction_type)
        );
      },

      // Names of the fields the duplicate check still needs
      duplicateCheckMissingFields() {
        const { transaction_type: type, config, date } = this.form;
        const [account, payee] =
          type === 'withdrawal'
            ? [config.account_from_id, config.account_to_id]
            : [config.account_to_id, config.account_from_id];

        return [
          !account && __('account'),
          !payee && __('payee'),
          !(parseFloat(config.amount_from) > 0) && __('amount'),
          !date && __('date'),
        ].filter(Boolean);
      },

      // What identifies the purchase for the duplicate check, or null while it is incomplete or not checkable
      duplicateCheckPayload() {
        const { transaction_type: type, config, date } = this.form;

        if (
          !this.isDuplicateCheckable ||
          this.duplicateCheckMissingFields.length > 0
        ) {
          return null;
        }

        const isWithdrawal = type === 'withdrawal';

        return {
          config_type: 'standard',
          transaction_type: type,
          account_id: isWithdrawal
            ? config.account_from_id
            : config.account_to_id,
          payee_id: isWithdrawal
            ? config.account_to_id
            : config.account_from_id,
          date,
          amount: config.amount_from,
          // The edited transaction, or the source of a clone: the user already knows about it
          exclude_transaction_id: ['edit', 'clone'].includes(this.action)
            ? this.form.id || null
            : null,
        };
      },

      showAiBanner() {
        return this.hasAiRecommendations && !this.aiBannerDismissed;
      },

      hasDuplicateMatches() {
        return (
          this.duplicateMatches.transactions.length > 0 ||
          this.duplicateMatches.documents.length > 0
        );
      },

      // Closing a document is done by saving a new transaction; editing one cannot do it
      canCloseDocuments() {
        return this.action !== 'edit';
      },

      // Account TO and FROM labels based on transaction type
      accountFromFieldLabel() {
        return ['withdrawal', 'transfer'].includes(this.form.transaction_type)
          ? __('Account from')
          : __('Payee');
      },

      accountToFieldLabel() {
        return ['deposit', 'transfer'].includes(this.form.transaction_type)
          ? __('Account to')
          : __('Payee');
      },

      // Return only those callback options, which are available based on the current form state
      activeCallbackOptions() {
        return this.callbackOptions.filter((option) => option.enabled);
      },

      // Amount from label is different for transfer
      ammountFromFieldLabel() {
        return this.exchangeRatePresent ? __('Amount from') : __('Amount');
      },

      /**
       * Computes the currency label based on the transaction type and account currency.
       *
       * - For 'withdrawal' and 'transfer' transaction types, it returns the currency symbol
       *   of the source account (`from.account_currency`).
       * - For 'deposit' transaction type, it returns the currency symbol of the destination
       *   account (`to.account_currency`).
       * - If no matching conditions are met or the account currency is unavailable, it returns an empty string.
       *
       * @returns {string} The currency symbol for the relevant account or an empty string.
       */
      // Decimal places of the transaction amount's currency; when the currency has no
      // configured precision, use the same default Intl applies when formatting it.
      amountPrecision() {
        const currency =
          this.form.transaction_type === 'deposit'
            ? this.to.account_currency
            : this.from.account_currency;

        if (!currency) {
          return 2;
        }

        return getCurrencyDecimals(currency, this.locale);
      },

      ammountFromCurrencyLabel() {
        if (['withdrawal', 'transfer'].includes(this.form.transaction_type)) {
          if (this.from.account_currency) {
            return getCurrencySymbol(
              this.locale,
              this.from.account_currency.iso_code,
            );
          }
        }

        if (this.form.transaction_type === 'deposit') {
          if (this.to.account_currency) {
            return getCurrencySymbol(
              this.locale,
              this.to.account_currency.iso_code,
            );
          }
        }

        return '';
      },

      // Calculate the summary of all existing items and their values, using
      // exact decimal arithmetic to avoid float drift accumulating across items.
      allocatedAmount() {
        return this.form.items
          .reduce(
            (amount, item) => amount.plus(new Decimal(item.amount || 0)),
            new Decimal(0),
          )
          .toNumber();
      },

      // Provide the base currency from the global scope for the template
      baseCurrency() {
        return window.YAFFA.userSettings.baseCurrency;
      },

      // The parts of the allocation progress bar. When more is allocated than the total, the whole bar is the
      // allocated amount, split into the total and the excess.
      allocation() {
        const total = new Decimal(
          Math.max(Number(this.form.config.amount_from) || 0, 0),
        );
        const difference = total.minus(this.allocatedAmount).toNumber();
        const scale = Math.max(total.toNumber(), this.allocatedAmount);
        const percent = (value) =>
          scale > 0 ? Math.max((value / scale) * 100, 0) : 0;

        return {
          total: total.toNumber(),
          remaining: Math.max(difference, 0),
          excess: Math.max(-difference, 0),
          allocatedPercent: percent(
            Math.min(total.toNumber(), this.allocatedAmount),
          ),
          excessPercent: percent(-difference),
        };
      },
      remainingAmountToPayeeDefault() {
        if (this.payeeCategory.id && !isNaN(this.form.config.amount_from)) {
          return new Decimal(this.form.config.amount_from || 0)
            .minus(this.allocatedAmount)
            .toNumber();
        }
        return 0;
      },

      remainingAmountNotAllocated() {
        if (!this.payeeCategory.id && !isNaN(this.form.config.amount_from)) {
          return new Decimal(this.form.config.amount_from || 0)
            .minus(this.allocatedAmount)
            .toNumber();
        }

        return 0;
      },

      payeeDefaultCategory() {
        return this.payeeCategory.id;
      },

      // Return ID of payee, if present in any of fields
      payeeId() {
        if (this.form.transaction_type === 'withdrawal') {
          return this.form.config.account_to_id;
        }

        if (this.form.transaction_type === 'deposit') {
          return this.form.config.account_from_id;
        }

        return undefined;
      },

      // Return ID of account, if present any of fields (using account from in transfer)
      accountId() {
        if (this.form.transaction_type === 'deposit') {
          return this.form.config.account_to_id;
        }

        return this.form.config.account_from_id;
      },

      // Indicates if transaction type is transfer, and currencies of accounts are different
      exchangeRatePresent() {
        return (
          this.from.account_currency &&
          this.to.account_currency &&
          this.from.account_currency.id !== this.to.account_currency.id
        );
      },

      exchangeRate() {
        const from = this.form.config.amount_from;
        const to = this.form.config.amount_to;

        if (from && to) {
          return (Number(to) / Number(from)).toFixed(4);
        }

        return 0;
      },

      transactionTypeIsTransfer() {
        return this.form.transaction_type === 'transfer';
      },

      // Native <input type="date"> needs a 'YYYY-MM-DD' string, while
      // form.date may hold a Date object (see toRRuleDate above) - this
      // bridges the two without changing the stored type.
      dateInput: {
        get() {
          return toDateInputValue(this.form.date);
        },
        set(value) {
          this.form.date = value || null;
        },
      },

      // Predicts whether catching up to today would close this schedule, by checking
      // whether the rule (anchored at start_date, same as the backend's
      // TransactionSchedule::catchUpToDate()) has any occurrence left on or after
      // today. next_date doesn't need to be considered separately: it's always one of
      // the rule's own occurrences, so "no occurrence on/after today anywhere in the
      // rule" and "no occurrence on/after today reachable from next_date" agree.
      catchUpMayCloseSchedule() {
        if (this.action !== 'enter') {
          return false;
        }

        const schedule = this.form.schedule_config;
        if (!schedule?.frequency || !schedule?.start_date) {
          return false;
        }

        const start = toRRuleDate(schedule.start_date);
        if (!start) {
          return false;
        }

        try {
          const rule = new RRule({
            freq: RRule[schedule.frequency],
            interval: schedule.interval || 1,
            dtstart: start,
            until: schedule.end_date ? toRRuleDate(schedule.end_date) : null,
            count: schedule.count || null,
            byweekday: schedule.by_day
              ? byDayToRRuleWeekday(schedule.by_day)
              : null,
            bymonth: schedule.by_month || null,
          });

          return rule.after(toRRuleDate(new Date()), true) === null;
        } catch {
          return false;
        }
      },

      // Do we allow the user to edit the base settings?
      isBaseSettingsEditsAllowed() {
        return ['create', 'finalize', 'template'].includes(this.action);
      },

      // Check if any items have AI recommendations
      hasAiRecommendations() {
        return this.form.items.some(
          (item) =>
            item.recommended_category_id || item.description || item.match_type,
        );
      },
    },

    watch: {
      // Re-run the duplicate check whenever the purchase's identifying fields change
      duplicateCheckPayload(payload) {
        this.scheduleDuplicateCheck(payload);
      },

      remainingAmountToPayeeDefault(newAmount) {
        // Negative when too much is allocated, which the server reports for the items
        this.form.remaining_payee_default_amount = Math.max(newAmount, 0);
      },

      payeeDefaultCategory(newId) {
        this.form.remaining_payee_default_category_id = newId;
      },

      // On change of new schedule start date, adjust original schedule end date to previous day
      'form.schedule_config.start_date': function (newDate) {
        this.syncScheduleStartDate(newDate);
      },

      transaction(transaction) {
        this.formLoaded = false;

        // TODO: consider using form.update()
        this.form.reset();

        // Copy values of existing transaction into component form data
        this.initializeTransaction();

        // Ensure that new transaction type is set
        // Transaction type is now directly the enum value string
        this.onChangeTransactionType(transaction.transaction_type, true);

        // Load default value for accounts
        const accountFromReady = this.getDefaultAccountDetails(
          transaction.config.account_from_id,
          'from',
        );
        const accountToReady = this.getDefaultAccountDetails(
          transaction.config.account_to_id,
          'to',
        );

        // Snapshot the settled post-load state as the isDirty() baseline - see
        // markFormClean(). onChangeTransactionType(..., true) above force-resets
        // config.account_from_id/account_to_id before the calls above
        // asynchronously repopulate them, so this must wait for both to settle
        // rather than snapshotting right after initializeTransaction().
        Promise.all([
          this.selectDataReady,
          accountFromReady,
          accountToReady,
        ]).then(() => {
          this.$nextTick(() => this.markFormClean());
        });
      },

      // Remove the form date value when schedule is enabled, and restore it when disabled
      'form.schedule': function (newState) {
        if (this.initializingTransaction) {
          return;
        }

        if (newState) {
          this.form.date = null;
        } else {
          this.form.date = toIsoDateString();
        }
      },
    },

    created() {
      // Copy values of existing transaction into component form data
      this.initializeTransaction();

      // The initial type may already be transfer (clone, edit, URL preset), which
      // onChangeTransactionType() never sees
      this.callbackOptions.find(
        (x) => x.value === 'returnToSecondaryAccount',
      ).enabled = this.form.transaction_type === 'transfer';

      // The shared reference data behind the account/payee selects (not reactive: it is read on demand)
      this.selectData = null;
      this.pendingActivations = [];
      this.loadReferenceData();
    },

    mounted() {
      this.accountSelects = {};
      this.initializeAccountSelect('from');
      this.initializeAccountSelect('to');

      // Load default values for the accounts, based on transaction type
      const accountFromReady = this.getDefaultAccountDetails(
        this.transaction?.config?.account_from_id,
        'from',
      );
      const accountToReady = this.getDefaultAccountDetails(
        this.transaction?.config?.account_to_id,
        'to',
      );

      // Initial sync between schedules, if applicable
      this.syncScheduleStartDate(this.form.schedule_config.start_date);

      // Initialize tooltips
      initializeBootstrapTooltips(this.$el);

      // Snapshot the settled post-load state (reference data and both account details
      // loaded and synced into form.config) as the isDirty() baseline.
      Promise.all([
        this.selectDataReady,
        accountFromReady,
        accountToReady,
      ]).then(() => {
        this.$nextTick(() => this.markFormClean());
      });
    },

    beforeUnmount() {
      clearTimeout(this.duplicateCheckTimer);
      this.accountSelects.from?.destroy();
      this.accountSelects.to?.destroy();
    },

    methods: {
      getCurrencySymbol,
      toFormattedCurrency,

      // In the currency of the account; a plain number until an account is selected
      formatAmount(amount) {
        const { account_currency: currency } =
          this.form.transaction_type === 'deposit' ? this.to : this.from;

        return currency
          ? toFormattedCurrency(amount, this.locale, currency)
          : amount;
      },

      // Debounced, and only the latest response is used. The check is informational: a failure only shows in the status line.
      scheduleDuplicateCheck(payload) {
        clearTimeout(this.duplicateCheckTimer);
        const requestId = ++this.duplicateCheckRequestId;

        if (!payload) {
          this.duplicateCheckStatus = 'incomplete';
          this.applyDuplicateMatches({ transactions: [], documents: [] });
          return;
        }

        // Set before the debounce, so an earlier result is never shown for the new values
        this.duplicateCheckStatus = 'checking';

        this.duplicateCheckTimer = setTimeout(() => {
          window.axios
            .post(window.route('api.v1.transactions.duplicate-check'), payload)
            .then((response) => {
              if (requestId === this.duplicateCheckRequestId) {
                this.applyDuplicateMatches(response.data);
                this.duplicateCheckStatus = 'done';
              }
            })
            .catch(() => {
              if (requestId === this.duplicateCheckRequestId) {
                this.applyDuplicateMatches({ transactions: [], documents: [] });
                this.duplicateCheckStatus = 'failed';
              }
            });
        }, 500);
      },

      showDuplicateWarning() {
        this.$refs.duplicateWarning.scrollIntoView({ block: 'center' });
        this.$refs.duplicateWarning.focus({ preventScroll: true });
      },

      applyDuplicateMatches(matches) {
        // The document being finalized is not a duplicate of its own transaction
        this.duplicateMatches = {
          ...matches,
          documents: matches.documents.filter(
            (d) => d.id !== this.aiDocumentId,
          ),
        };
        matches = this.duplicateMatches;

        // A document that no longer matches cannot be closed by this transaction
        if (
          this.form.close_ai_document_id !== null &&
          !matches.documents.some(
            (d) => d.id === this.form.close_ai_document_id,
          )
        ) {
          this.form.close_ai_document_id = null;
        }
      },

      // One document can be closed per saved transaction
      toggleCloseDocument(documentId, checked) {
        this.form.close_ai_document_id = checked ? documentId : null;
      },

      initializeTransaction() {
        this.initializingTransaction = true;

        if (this.transaction && Object.keys(this.transaction).length > 0) {
          // Populate form data with already known values
          this.form.id = this.transaction.id;
          // Transaction type is now directly the enum value string
          this.form.transaction_type = this.transaction.transaction_type;

          // Populate date from source transaction as a plain 'YYYY-MM-DD' string - a Date
          // object here would be re-expressed in UTC by JSON.stringify() on submit, shifting
          // the calendar day for anyone east of UTC unless the field happens to get touched.
          this.form.date = toDateInputValue(this.transaction.date) || null;

          this.form.comment = this.transaction.comment;
          this.form.schedule = this.transaction.schedule ?? false;
          this.form.reconciled = this.transaction.reconciled ?? false;

          // Copy configuration
          // Amounts may arrive as fixed-scale decimal strings (e.g. "12.5000" from
          // MoneyCast or an AI draft) - Number() drops the trailing zeros, the same
          // way MathInput normalizes what the user types.
          const toAmount = (value) =>
            value === null || value === undefined || value === ''
              ? value
              : Number(value);
          this.form.config.amount_from = toAmount(
            this.transaction.config.amount_from,
          );
          this.form.config.amount_to = toAmount(
            this.transaction.config.amount_to,
          );
          this.form.config.account_from_id =
            this.transaction.config.account_from_id;
          this.form.config.account_to_id =
            this.transaction.config.account_to_id;

          // Copy transaction items from either saved transaction or AI draft
          // Both sources use 'transaction_items' key for consistency
          //
          // Property mapping between sources:
          // - Saved transactions: Have category_id, comment, tags (from database)
          // - AI drafts: Have description, recommended_category_id, match_type, confidence_score (ephemeral AI metadata)
          //
          // Note: AI-specific properties (description, match_type, confidence_score) are used during
          // finalization but NOT persisted to the database. Only the user-selected category_id and
          // optional comment are saved. The 'description' field is preserved for category learning.
          //
          // form.reset() (called by the transaction watcher before this runs) restores items from
          // the last markFormClean() snapshot, not an empty array - so this must be cleared explicitly
          // or items from a previously opened transaction leak into this one.
          this.form.items = [];
          if (this.transaction.transaction_items?.length > 0) {
            this.transaction.transaction_items
              .map((item) => this.normalizeTransactionItem(item))
              .forEach((item) => this.form.items.push(item));
          }

          // Copy schedule config. Dates are kept as plain 'YYYY-MM-DD' strings, never
          // Date objects - a Date survives fine in the UI (toDateInputValue reads it with
          // local getters), but JSON.stringify() on submit serializes it via toISOString(),
          // which re-expresses it in UTC and can shift the calendar day back by one for
          // anyone east of UTC unless the field happens to get touched (which replaces it
          // with a string via the date input's setter, masking the bug).
          if (this.transaction.transaction_schedule) {
            this.form.schedule_config.frequency =
              this.transaction.transaction_schedule.frequency;
            this.form.schedule_config.count =
              this.transaction.transaction_schedule.count;
            this.form.schedule_config.interval =
              this.transaction.transaction_schedule.interval;
            this.form.schedule_config.by_day =
              this.transaction.transaction_schedule.by_day;
            this.form.schedule_config.by_month =
              this.transaction.transaction_schedule.by_month;

            this.form.schedule_config.start_date =
              toDateInputValue(
                this.transaction.transaction_schedule.start_date,
              ) || null;
            this.form.schedule_config.next_date =
              toDateInputValue(
                this.transaction.transaction_schedule.next_date,
              ) || null;
            this.form.schedule_config.automatic_recording =
              this.transaction.transaction_schedule.automatic_recording;
            this.form.schedule_config.end_date =
              toDateInputValue(
                this.transaction.transaction_schedule.end_date,
              ) || null;

            this.form.schedule_config.inflation =
              this.transaction.transaction_schedule.inflation;
          }

          // If creating a schedule clone, we need to duplicate the schedule config, and make some adjustments
          if (this.action === 'replace') {
            this.form.original_schedule_config = {};
            this.form.original_schedule_config.frequency =
              this.form.schedule_config.frequency;
            this.form.original_schedule_config.count =
              this.form.schedule_config.count;
            this.form.original_schedule_config.interval =
              this.form.schedule_config.interval;
            this.form.original_schedule_config.by_day =
              this.form.schedule_config.by_day;
            this.form.original_schedule_config.by_month =
              this.form.schedule_config.by_month;
            this.form.original_schedule_config.inflation =
              this.form.schedule_config.inflation;
            // Already a plain string at this point (see the schedule_config copy above).
            this.form.original_schedule_config.start_date =
              this.form.schedule_config.start_date;
            this.form.original_schedule_config.automatic_recording =
              this.form.schedule_config.automatic_recording;

            // Reset the next date of the original schedule config to set it ended
            this.form.original_schedule_config.next_date = null;

            // Set new schedule start date to today
            this.form.schedule_config.start_date = toIsoDateString();

            // If this is a schedule, then set the new next date to today
            if (this.form.schedule) {
              this.form.schedule_config.next_date = toIsoDateString();
            }

            // The end date carried over from the original schedule may now be
            // in the past relative to the new start date - the new schedule
            // can't already be over before its first occurrence, so clear it.
            const newEndDateValue = toDateInputValue(
              this.form.schedule_config.end_date,
            );
            const newStartDateValue = toDateInputValue(
              this.form.schedule_config.start_date,
            );
            if (newEndDateValue && newEndDateValue < newStartDateValue) {
              this.form.schedule_config.end_date = null;
            }

            // Set original schedule end date to today - 1 day
            const originalEndDate = new Date();
            originalEndDate.setDate(originalEndDate.getDate() - 1);
            this.form.original_schedule_config.end_date =
              toIsoDateString(originalEndDate);
          }
        }

        // Assign AI document ID passed to the form for future reference when saving the transaction
        this.form.ai_document_id = this.aiDocumentId;
        this.form.transaction_template_id = this.transactionTemplateId;

        // Set form action
        this.form.action = this.action;

        this.$nextTick(() => {
          this.initializingTransaction = false;
        });

        // The originalData snapshot itself is taken once the account/payee details
        // requested by the caller (mounted()/the transaction watcher) have finished
        // loading - see markFormClean() and its call sites. Assigning config.account_*_id
        // above doesn't keep form.originalData in sync the way form.update() does, and
        // those fields can still be reset and asynchronously repopulated afterwards
        // (e.g. onChangeTransactionType(..., true) forcing a reset before the accounts
        // are reselected), so snapshotting here would capture a transient, not final, state.
      },

      // Snapshot the current state as the "clean" baseline isDirty() compares against.
      markFormClean() {
        this.form.update(this.form.data());
        this.formLoaded = true;
      },

      normalizeTransactionItem(rawItem) {
        const item = { ...rawItem };

        item.id = this.itemCounter++;
        // A template item may have no amount yet
        item.amount =
          this.draftDecimal(item.amount) === null ? null : Number(item.amount);
        item.learnRecommendation = true;

        item.category_full_name =
          item.category_full_name || item.category?.full_name || null;

        item.recommended_category_full_name =
          item.recommended_category_full_name ||
          item.recommended_category?.full_name ||
          null;

        item.description = item.description || null;
        item.match_type = item.match_type || null;
        item.confidence_score = item.confidence_score || null;

        return item;
      },

      changeTransactionType: function (event) {
        // Get new type from event
        const newState = event.currentTarget.getAttribute('value');

        // Get existing type from form
        const oldState = this.form.transaction_type;

        // Ignore event if no actual change has happened
        if (newState === oldState) {
          return false;
        }

        // Nothing to lose, so no need to bother the user
        if (!this.typeChangeLosesData(newState)) {
          this.onChangeTransactionType(newState, false);
          return;
        }

        // Confirm transaction type change with user
        const target = event.currentTarget;
        confirmAction(
          __(
            'Are you sure, you want to change the transaction type? Some data might get lost.',
          ),
          { icon: 'warning', target: this.swalTargetSelector },
        ).then((result) => {
          if (result.isConfirmed) {
            this.onChangeTransactionType(newState, false);
          } else {
            target.blur();
          }
        });
      },

      // Mirrors what onChangeTransactionType() resets: a selected account/payee on a side
      // whose kind changes, and all items when moving to transfer
      typeChangeLosesData(newState) {
        const sideLost = (side) =>
          this.getAccountType(side) !== this.getAccountType(side, newState) &&
          !!this.form.config['account_' + side + '_id'];

        return (
          sideLost('from') ||
          sideLost('to') ||
          (newState === 'transfer' && this.form.items.length > 0)
        );
      },

      /**
       * @param {string} newState
       * @param {boolean} forceUpdate
       */
      onChangeTransactionType(newState, forceUpdate) {
        const oldTypeFrom = this.getAccountType('from');
        const oldTypeTo = this.getAccountType('to');

        this.form.transaction_type = newState;

        // Reassign account FROM functionality, if changed
        if (oldTypeFrom !== this.getAccountType('from') || forceUpdate) {
          // Account (currency) is always reset
          this.resetAccount('from');
          // Payee data is reset only if new type is payee
          if (this.getAccountType('from') !== 'account') {
            this.resetPayee();
          }

          this.initializeAccountSelect('from');
        }

        // Reassign account TO functionality, if changed
        if (oldTypeTo !== this.getAccountType('to') || forceUpdate) {
          this.resetAccount('to');
          if (this.getAccountType('to') !== 'account') {
            this.resetPayee();
          }

          this.initializeAccountSelect('to');
        }

        // Remove all items, if transaction type is transfer
        if (this.form.transaction_type === 'transfer') {
          this.form.items = [];
        }

        // Update callback options
        const foundCallbackIndex = this.callbackOptions.findIndex(
          (x) => x.value === 'returnToSecondaryAccount',
        );
        this.callbackOptions[foundCallbackIndex]['enabled'] =
          newState === 'transfer';

        // Ensure, that selected item is enabled. Otherwise, set to first enabled option
        const selectedCallbackIndex = this.callbackOptions.findIndex(
          (x) => x.value === this.callback,
        );
        if (!this.callbackOptions[selectedCallbackIndex].enabled) {
          this.callback = this.callbackOptions.find((option) => option.enabled)[
            'value'
          ];
        }
      },

      // Add a new empty item to list of transaction items
      addTransactionItem() {
        this.form.items.push({
          id: this.itemCounter++,
          learnRecommendation: true,
        });
      },

      removeTransactionItem(index) {
        this.form.items.splice(index, 1);
      },

      updateTransactionItem({ index, field, value }) {
        this.form.items[index][field] = value;
      },

      replaceTransactionItems(items) {
        this.itemCounter = Math.max(
          this.itemCounter,
          ...items.map((item) => Number(item.id) + 1 || 0),
        );
        this.form.items = items;
      },

      // Check if TO or FROM is account or payee
      getAccountType(type, transactionType = this.form.transaction_type) {
        if (transactionType === 'withdrawal') {
          return type === 'from' ? 'account' : 'payee';
        }
        if (transactionType === 'deposit') {
          return type === 'from' ? 'payee' : 'account';
        }

        // Transfer
        return 'account';
      },

      // Account has been removed, its properties need to be removed
      resetAccount(type) {
        this.form.config['account_' + type + '_id'] = null;
        this[type].account_currency = null;
      },

      // Payee has been removed, its properties need to be removed
      resetPayee() {
        this.payeeCategory.id = null;
        this.payeeCategory.text = null;
      },

      getPlaceholder(type) {
        if (this.getAccountType(type) === 'account') {
          return __('Select account');
        }
        return __('Select payee');
      },

      // Load the shared reference data (accounts, payees, categories, usage). Everything the selects show,
      // and the currency/default category looked up on selection, comes from it - no per-click requests.
      loadReferenceData() {
        this.selectDataError = false;
        this.selectDataReady = loadSelectData().then(
          (data) => {
            this.selectData = data;
            ['from', 'to'].forEach((side) => {
              const select = this.accountSelects?.[side];
              if (select?.isLocked) {
                unlockSelect(select, this.getPlaceholder(side));
              }
            });
          },
          (error) => {
            this.selectDataError = true;
            throw error;
          },
        );
        // The rejection is surfaced through selectDataError; callers that chain on it handle it themselves
        this.selectDataReady.catch(() => {});

        return this.selectDataReady;
      },

      // Retry a failed load, then apply the presets that were waiting for it
      retrySelectData() {
        this.loadReferenceData().then(() => {
          const config = this.transaction?.config;
          Promise.all([
            this.getDefaultAccountDetails(config?.account_from_id, 'from'),
            this.getDefaultAccountDetails(config?.account_to_id, 'to'),
          ]).then(() => {
            this.$nextTick(() => this.markFormClean());
          });
        });
      },

      // Accounts or payees, depending on what this side is for the current transaction type
      getEntities(type) {
        return this.getAccountType(type) === 'account'
          ? this.selectData.accounts
          : this.selectData.payees;
      },

      findEntity(type, id) {
        return this.getEntities(type).find((e) => e.id === Number(id));
      },

      toSelectItem(entity) {
        return {
          id: entity.id,
          text: entity.name,
          alias: entity.alias,
          active: entity.active,
        };
      },

      // Everything selectable on one side, except what the other side already holds
      selectableEntities(type) {
        const otherType = type === 'from' ? 'to' : 'from';
        const otherId = Number(
          this.form.config['account_' + otherType + '_id'],
        );

        return this.getEntities(type).filter((e) => e.id !== otherId);
      },

      // Most used / recent / alphabetical suggestions for one side. A payee is ranked by how often it was
      // used with the account chosen on the other side.
      suggestionGroups(type) {
        if (!this.selectData) {
          return [];
        }

        const usage = standardUsage(this.selectData.usage, {
          transactionType: this.form.transaction_type,
          side: type,
          anchorId:
            this.getAccountType(type) === 'payee' ? this.accountId : null,
        });
        const { mostUsed, recent, fill } = rankByUsage(
          this.selectableEntities(type).filter((e) => e.active),
          usage,
        );

        return [
          { id: 'most-used', label: __('Most used'), items: mostUsed },
          { id: 'recent', label: __('Recent'), items: recent },
          { id: 'other', label: __('Other'), items: fill },
        ].map((group) => ({
          ...group,
          items: group.items.map((e) => this.toSelectItem(e)),
        }));
      },

      searchEntities(type, term) {
        if (!this.selectData) {
          return [];
        }

        return searchEntities(this.selectableEntities(type), term)
          .slice(0, 50)
          .map((e) => ({ ...this.toSelectItem(e), matchedVia: e.matchedVia }));
      },

      // (Re)create the account/payee select of one side: what it lists depends on the transaction
      // type, so a type change recreates it (empty)
      initializeAccountSelect(type) {
        this.accountSelects[type]?.destroy();
        const select = markRaw(
          createLocalSelect(document.getElementById('account_' + type), {
            suggestions: () => this.suggestionGroups(type),
            search: (term) => this.searchEntities(type, term),
            placeholder: this.getPlaceholder(type),
            onSelect: (item) => this.onAccountPicked(type, item),
            onClear: () => {
              this.resetAccount(type);
              if (this.getAccountType(type) === 'payee') {
                this.resetPayee();
              }
            },
          }),
        );
        this.accountSelects[type] = select;

        if (!this.selectData) {
          lockSelect(select, __('Loading…'));
        }
      },

      // A user's pick from the dropdown: an inactive entity is reactivated first
      onAccountPicked(type, item) {
        const id = Number(item.id);
        this.onAccountSelected(type, id);

        if (item.active !== false) {
          return;
        }

        const kind =
          this.getAccountType(type) === 'account' ? 'accounts' : 'payees';
        // Tracked, so onSubmit() can wait for it: restoreReactivated() must see this entity
        const activation = window.axios
          .patch(
            window.route('api.v1.account-entities.patch-active', {
              accountEntity: id,
            }),
            { active: true },
          )
          .then(() => {
            upsertEntity(kind, { id, active: true });
            this.reactivated.push({ id, kind, name: item.text });
          })
          .catch(() => {
            toastHelpers.showErrorToast(
              __('Could not reactivate :name.', { name: item.text }),
            );
            // A newer pick on this side must stay untouched
            if (this.form.config['account_' + type + '_id'] !== id) {
              return;
            }
            this.accountSelects[type].clear(true);
            this.resetAccount(type);
            if (this.getAccountType(type) === 'payee') {
              this.resetPayee();
            }
          });
        this.pendingActivations.push(activation);
      },

      // Store the selected account/payee and take what depends on it (currency, payee default category) from
      // the preloaded data. Returns a promise, so presets can wait before the form is treated as loaded.
      onAccountSelected(type, id) {
        id = Number(id);
        this.form.config['account_' + type + '_id'] = id;

        return this.selectDataReady.then(() => {
          const entity = this.findEntity(type, id);

          if (this.getAccountType(type) === 'account') {
            this[type].account_currency =
              this.selectData.currencies.get(entity?.currency_id) ?? null;
            return;
          }

          const category = this.selectData.categories.find(
            (c) => c.id === entity?.category_id,
          );
          this.payeeCategory.id = category?.id ?? null;
          this.payeeCategory.text = category?.full_name ?? null;
        });
      },

      // Select an account/payee from code, with the same side effects as a user selection
      presetAccount(type, id, name) {
        setSelected(
          this.accountSelects[type],
          { id, text: name },
          { silent: true },
        );

        return this.onAccountSelected(type, id);
      },

      getDefaultAccountDetails(account_entity_id, type) {
        if (!account_entity_id) {
          return;
        }

        if (!['account', 'payee'].includes(this.getAccountType(type))) {
          return;
        }

        // Returned so callers can wait for the preset to settle before treating the form as loaded.
        return this.selectDataReady.then(() => {
          const entity = this.findEntity(type, account_entity_id);

          return entity
            ? this.presetAccount(type, entity.id, entity.name)
            : undefined;
        });
      },

      // Put back the entities reactivated for this transaction, once it is saved
      restoreReactivated() {
        if (this.deactivateAfterSave) {
          this.reactivated.forEach(({ id, kind }) => {
            window.axios
              .patch(
                window.route('api.v1.account-entities.patch-active', {
                  accountEntity: id,
                }),
                { active: false },
              )
              .then(() => upsertEntity(kind, { id, active: false }))
              .catch(() => {});
          });
        }
        this.reactivated = [];
      },

      onCancel() {
        if (!this.isDirty()) {
          this.notifyReactivatedStayActive();
          this.$emit('cancel');
          return false;
        }

        confirmAction(__('Are you sure you want to discard any changes?'), {
          icon: 'warning',
          target: this.swalTargetSelector,
        }).then((result) => {
          if (result.isConfirmed) {
            this.notifyReactivatedStayActive();
            this.$emit('cancel');
          }
        });
        return false;
      },

      notifyReactivatedStayActive() {
        if (this.reactivated.length > 0 && this.deactivateAfterSave) {
          toastHelpers.showInfoToast(
            __(
              'Reactivated items stay active, because the transaction was not saved.',
            ),
          );
        }
      },

      // True once any field differs from its state right after the form finished
      // loading (new/cloned/editing/finalizing, etc - see the originalData snapshot
      // at the end of initializeTransaction()).
      isDirty() {
        return (
          JSON.stringify(this.form.data()) !==
          JSON.stringify(this.form.originalData)
        );
      },

      async onSubmit() {
        // Let in-flight reactivations settle (they never reject; failures clear the selection)
        await Promise.all(this.pendingActivations);

        // Some preparation before submitting the form

        // Adjust the "amount to" value. It needs to match the "amount from" value, if the currencies are the same,
        // or if only one of the values is set
        if (
          !this.from.account_currency ||
          !this.to.account_currency ||
          this.from.account_currency.iso_code ===
            this.to.account_currency.iso_code
        ) {
          this.form.config.amount_to = this.form.config.amount_from;
        }

        if (this.isTemplate) {
          this.saveTemplate(this.buildTemplateDraft());
          return;
        }

        // Editing an existing transaction needs PATCH method
        if (this.action === 'edit') {
          this.form
            .patch(
              this.route('api.v1.transactions.update-standard', {
                transaction: this.form.id,
              }),
              this.form,
            )
            .then((response) => {
              this.restoreReactivated();
              this.$emit(
                'success',
                processTransaction(response.data.transaction),
                {
                  callback: this.callback,
                  categoryLearningSummary:
                    response.data.category_learning_summary,
                },
              );
            });
          return;
        }

        // Any type of new transaction needs POST method
        this.form
          .post(this.route('api.v1.transactions.store-standard'), this.form)
          .then((response) => {
            // Count it into the suggestions, so the next entry in this page session ranks correctly
            if (this.selectData) {
              applySavedTransaction(this.selectData.usage, {
                ...response.data.transaction,
                config_type: 'standard',
              });
            }
            this.restoreReactivated();
            this.$emit(
              'success',
              processTransaction(response.data.transaction),
              {
                callback: this.callback,
                categoryLearningSummary:
                  response.data.category_learning_summary,
              },
            );
          });
      },

      // Only the filled fields, in the draft format shared with AI documents (schema v2)
      buildTemplateDraft() {
        const config = this.compactDraftPart({
          account_from_id: this.draftId(this.form.config.account_from_id),
          account_to_id: this.draftId(this.form.config.account_to_id),
          amount_from: this.draftDecimal(this.form.config.amount_from),
          amount_to: this.draftDecimal(this.form.config.amount_to),
        });

        const items = this.form.items
          .map((item) => {
            // Existing tags are objects or IDs; a tag typed in as new text cannot be stored yet
            const tagIds = (item.tags || [])
              .map((tag) => this.draftId(tag?.id ?? tag))
              .filter((id) => Number.isInteger(id));

            return this.compactDraftPart({
              category_id: this.draftId(item.category_id),
              amount: this.draftDecimal(item.amount),
              comment: item.comment,
              tag_ids: tagIds.length > 0 ? tagIds : null,
            });
          })
          .filter((item) => Object.keys(item).length > 0);

        return {
          schema_version: 2,
          config_type: 'standard',
          transaction_type: this.form.transaction_type,
          ...this.compactDraftPart({ comment: this.form.comment }),
          config,
          ...(items.length > 0 ? { transaction_items: items } : {}),
        };
      },

      setPayee(payee) {
        // Determine which of the accounts need update
        if (!['withdrawal', 'deposit'].includes(this.form.transaction_type)) {
          return;
        }

        // A payee created or reactivated in the modal is not in the preloaded data yet
        upsertEntity('payees', {
          id: payee.id,
          name: payee.name,
          alias: payee.alias ?? null,
          active: payee.active ?? true,
          category_id: payee.config?.category_id ?? null,
        }).then(() =>
          this.presetAccount(
            this.form.transaction_type === 'withdrawal' ? 'to' : 'from',
            payee.id,
            payee.name,
          ),
        );
      },

      // Sync the standard schedule start date to the cloned schedule end date
      syncScheduleStartDate(newDate) {
        if (
          !newDate ||
          !this.form.original_schedule_config ||
          !this.$refs.scheduleOriginal ||
          this.$refs.scheduleOriginal.allowCustomization
        ) {
          return;
        }
        const date = parseIsoDate(newDate);
        if (!date) {
          return;
        }
        const endDate = new Date(date);
        endDate.setDate(endDate.getDate() - 1);
        this.form.original_schedule_config.end_date = toIsoDateString(endDate);
      },
      __,

      transactionTypeBaseClass(transactionType) {
        // Are edits allowed?
        if (this.isBaseSettingsEditsAllowed) {
          return (
            'btn-outline-primary' +
            (this.form.transaction_type === transactionType ? ' active' : '')
          );
        }

        // Edits are not allowed, so we need to disable the button, while still making it optionally look selected
        if (this.form.transaction_type === transactionType) {
          return 'btn-primary';
        }

        return 'btn-outline-primary';
      },
    },
  };
</script>

<style scoped>
  .allocation-swatch {
    display: inline-block;
    width: 0.8em;
    height: 0.8em;
    margin-right: 0.25rem;
    border-radius: 0.15em;
  }

  @media (min-width: 576px) {
    .block-label {
      display: block;
    }
  }

  @media (max-width: 575.98px) {
    .block-label {
      margin-right: 10px;
    }
  }
</style>
