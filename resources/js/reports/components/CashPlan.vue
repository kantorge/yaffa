<template>
  <div>
    <div class="row g-3 mb-3">
      <div class="col-12 col-xl-auto">
        <div class="card h-100">
          <div class="card-body">
            <div class="d-flex align-items-end gap-2">
              <div class="flex-shrink-0">
                <label
                  class="form-label small text-muted text-nowrap mb-1"
                  for="cashPlanMonths"
                >
                  {{ __('Months ahead') }}
                </label>
                <select
                  id="cashPlanMonths"
                  v-model.number="months"
                  class="form-select form-select-sm"
                  :disabled="loading"
                  @change="load"
                >
                  <option v-for="n in [3, 6, 12, 18, 24]" :key="n" :value="n">
                    {{ n }}
                  </option>
                </select>
              </div>
              <div class="flex-grow-1">
                <label
                  class="form-label small text-muted mb-1"
                  for="cashPlanBias"
                >
                  {{ __('Estimate') }}
                </label>
                <select
                  id="cashPlanBias"
                  v-model="bias"
                  class="form-select form-select-sm"
                  :disabled="loading"
                  @change="onBiasChange"
                >
                  <option value="neutral">{{ __('Neutral') }}</option>
                  <option value="conservative">{{ __('Conservative') }}</option>
                  <option value="conservative_rounded">
                    {{ __('Conservative and rounded') }}
                  </option>
                </select>
              </div>
              <button
                type="button"
                class="btn btn-sm btn-primary text-nowrap"
                :disabled="loading"
                :title="__('Reload')"
                :aria-label="__('Reload')"
                @click="load"
              >
                <i class="fa fa-fw fa-refresh"></i>
                <span class="d-none d-sm-inline ms-1">{{ __('Reload') }}</span>
              </button>
            </div>
          </div>
        </div>
      </div>
      <div v-if="loading" class="col-12 col-xl-auto">
        <div class="card h-100">
          <div
            class="card-body d-flex align-items-center gap-3"
            role="status"
            data-testid="cash-plan-busy"
          >
            <i class="fa fa-spinner fa-spin fs-4 text-primary"></i>
            <span>{{ busyMessage || __('Loading…') }}</span>
          </div>
        </div>
      </div>
      <template v-if="plan && !loading && !error">
        <div class="col-sm-4 col-xl cp-score">
          <div class="card h-100">
            <div class="card-body">
              <div class="text-muted small">{{ __('Safe to invest') }}</div>
              <div class="fs-4 text-success">
                {{ money(plan.total.safe_to_invest, plan.run.base_currency) }}
              </div>
            </div>
          </div>
        </div>
        <div class="col-sm-4 col-xl cp-score">
          <div class="card h-100">
            <div class="card-body">
              <div class="text-muted small">{{ __('Gap') }}</div>
              <div
                class="fs-4"
                :class="plan.total.gap > 0 ? 'text-danger' : 'text-muted'"
              >
                {{ money(plan.total.gap, plan.run.base_currency) }}
              </div>
            </div>
          </div>
        </div>
        <div class="col-sm-4 col-xl cp-score">
          <div class="card h-100">
            <div class="card-body">
              <div class="text-muted small">
                {{ __('Accounts outside their band') }}
              </div>
              <div class="fs-4">{{ outsideCount }}</div>
            </div>
          </div>
        </div>
      </template>
    </div>

    <div v-if="error" class="alert alert-danger">{{ error }}</div>
    <div v-else-if="loading" class="placeholder-glow">
      <span class="placeholder col-12" style="height: 300px"></span>
    </div>

    <template v-else-if="plan">
      <div
        v-if="plan.run.currencies_without_rates.length"
        class="alert alert-warning"
      >
        {{ __('reports.cashflow.missingRatesWarningPrefix') }}
        {{
          plan.run.currencies_without_rates
            .map((c) => `${c.name} (${c.iso_code})`)
            .join(', ')
        }}.
        {{ __('reports.cashflow.missingRatesWarningSuffix') }}
      </div>

      <div v-if="plan.run.summaries_outdated" class="alert alert-warning">
        {{
          __(
            'Some figures still come from summaries calculated before an upgrade, so transfers may show as income or expense. They are refreshed automatically every night, or recalculate them now in the maintenance settings.',
          )
        }}
      </div>

      <div v-if="!plan.accounts.length" class="alert alert-info">
        {{ __('There are no active accounts to plan for.') }}
      </div>

      <div class="card mb-3">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
          <div class="card-title me-auto">{{ __('Projected balance') }}</div>
          <a
            class="btn btn-sm btn-outline-secondary"
            data-testid="chart-cashflow-link"
            :href="cashflowUrl(chartKey === 'total' ? null : chartKey)"
            target="_blank"
            rel="noopener"
          >
            <i class="fa-solid fa-chart-line me-1"></i>
            {{ __('Open in cash flow') }}
          </a>
          <select
            v-model="chartKey"
            class="form-select form-select-sm w-auto"
            :aria-label="__('Account')"
            @change="drawChart"
          >
            <option value="total">{{ __('All accounts') }}</option>
            <option v-for="a in plan.accounts" :key="a.id" :value="a.id">
              {{ a.name }}
            </option>
          </select>
        </div>
        <div class="card-body">
          <div
            v-if="chartError"
            class="alert alert-danger d-flex align-items-center gap-2 mb-0"
            role="alert"
          >
            {{ __('The chart could not be displayed.') }}
            <button
              type="button"
              class="btn btn-sm btn-outline-danger ms-auto"
              @click="drawChart"
            >
              {{ __('Retry') }}
            </button>
          </div>
          <div v-else ref="chart" style="width: 100%; height: 350px"></div>
        </div>
      </div>

      <div class="card mb-3">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
          <div class="card-title me-auto">{{ __('Accounts') }}</div>
          <div
            v-if="plan.accounts.length"
            class="d-flex flex-wrap gap-1"
            role="group"
            :aria-label="__('Filter by verdict')"
            data-testid="verdict-filter"
          >
            <template v-for="option in verdictOptions" :key="option.key">
              <input
                :id="`cashPlanVerdict-${option.key}`"
                type="checkbox"
                class="btn-check"
                autocomplete="off"
                :checked="verdictFilter.includes(option.key)"
                :disabled="!option.count && !verdictFilter.includes(option.key)"
                @change="onVerdictToggle(option.key, $event)"
              />
              <label
                class="btn btn-sm btn-outline-secondary"
                :for="`cashPlanVerdict-${option.key}`"
              >
                {{ option.label }}
                <span class="badge ms-1" :class="option.class">{{
                  option.count
                }}</span>
              </label>
            </template>
          </div>
        </div>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead>
              <tr>
                <th></th>
                <th class="cp-col-account">
                  {{ __('Account and balance') }}
                  <i
                    class="fa-solid fa-circle-info text-muted"
                    :title="
                      __(
                        'The balance is the one at the start of this month, before the transactions recorded this month.',
                      )
                    "
                  ></i>
                </th>
                <th class="ps-4 pe-5 cp-col-band">{{ __('Band') }}</th>
                <th>{{ __('Verdict') }}</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="plan.accounts.length && !visibleAccounts.length">
                <td colspan="5" class="text-center text-muted py-3">
                  {{ __('No accounts found') }}
                </td>
              </tr>
              <template v-for="account in visibleAccounts" :key="account.id">
                <tr>
                  <td class="text-center">
                    <button
                      type="button"
                      class="btn btn-sm btn-link p-0"
                      :aria-expanded="!!expanded[account.id]"
                      :title="__('Show months')"
                      :aria-label="__('Show months')"
                      @click="expanded[account.id] = !expanded[account.id]"
                    >
                      <i
                        class="fa fa-fw"
                        :class="
                          expanded[account.id]
                            ? 'fa-angle-down'
                            : 'fa-angle-right'
                        "
                      ></i>
                    </button>
                  </td>
                  <td>
                    <div class="fw-semibold">
                      {{ account.name }}
                      <span
                        v-if="account.plan.credit_line"
                        class="badge text-bg-light border fw-normal ms-1"
                        >{{ __('Credit line') }}</span
                      >
                    </div>
                    <div
                      class="small"
                      :class="{ 'text-danger': account.current_balance < 0 }"
                    >
                      {{ money(account.current_balance, account.currency) }}
                    </div>
                  </td>
                  <td class="text-nowrap ps-4 pe-5">
                    <span v-if="!account.band" class="text-muted">{{
                      __('Not reviewed')
                    }}</span>
                    <span
                      v-else-if="account.band.min !== null"
                      class="fw-medium"
                    >
                      {{
                        bandLabel(account, account.band.min, account.band.max)
                      }}
                    </span>
                    <span
                      v-else-if="account.band.proposed_min !== null"
                      class="text-muted"
                    >
                      {{
                        bandLabel(
                          account,
                          account.band.proposed_min,
                          account.band.proposed_max,
                        )
                      }}
                      <i
                        class="fa-solid fa-wand-magic-sparkles ms-1"
                        :title="proposedHint"
                        :aria-label="proposedHint"
                      ></i>
                    </span>
                    <span v-else class="text-muted">{{
                      account.plan.credit_line
                        ? __('No credit limit set')
                        : __('No band set')
                    }}</span>
                    <template v-if="account.plan.credit_line">
                      <template v-if="creditUsages[account.id]">
                        <div
                          class="progress cp-usage mt-1"
                          role="img"
                          :aria-label="creditUsages[account.id].label"
                          data-testid="credit-usage"
                        >
                          <div
                            class="progress-bar"
                            :class="creditUsages[account.id].class"
                            :style="{
                              width: creditUsages[account.id].width + '%',
                            }"
                          ></div>
                        </div>
                        <div class="small mt-1">
                          {{ creditUsages[account.id].label }}
                        </div>
                      </template>
                    </template>
                    <div
                      v-else-if="account.band"
                      class="cp-range mt-1"
                      role="img"
                      :aria-label="rangeBars[account.id].label"
                    >
                      <div class="progress">
                        <div
                          class="progress-bar bg-transparent"
                          :style="{
                            width: rangeBars[account.id].bandLeft + '%',
                          }"
                        ></div>
                        <div
                          v-if="rangeBars[account.id].band"
                          class="progress-bar"
                          :class="rangeBars[account.id].band.class"
                          :style="{
                            width: rangeBars[account.id].band.width + '%',
                          }"
                          :title="rangeBars[account.id].band.title"
                        ></div>
                      </div>
                      <span
                        v-if="rangeBars[account.id].zero !== null"
                        class="cp-zero"
                        :style="{ left: rangeBars[account.id].zero + '%' }"
                      ></span>
                      <span
                        v-for="dot in rangeBars[account.id].dots"
                        :key="dot.key"
                        class="cp-dot"
                        :class="dot.class"
                        :style="{ left: dot.left + '%' }"
                        :title="dot.title"
                      ></span>
                    </div>
                  </td>
                  <td>
                    <div class="d-flex flex-wrap gap-1 mb-1">
                      <span
                        v-for="badge in verdictBadges(account)"
                        :key="badge.key"
                        class="badge"
                        :class="badge.class"
                        :title="badge.title"
                      >
                        {{ badge.label }}
                      </span>
                    </div>
                    <template v-if="account.verdict">
                      <!-- Within the limit, the usage bar already says it all -->
                      <div
                        v-if="account.verdict.type !== 'within_limit'"
                        class="small"
                      >
                        {{ verdictText(account) }}
                      </div>
                      <div
                        v-if="account.verdict.type === 'gap'"
                        class="small text-muted"
                      >
                        {{ bufferText(account) }}
                      </div>
                    </template>
                  </td>
                  <td class="text-end text-nowrap">
                    <button
                      type="button"
                      class="btn btn-sm btn-outline-secondary"
                      :title="__('Show on chart')"
                      :aria-label="__('Show on chart')"
                      @click="showOnChart(account.id)"
                    >
                      <i class="fa-solid fa-chart-area"></i>
                    </button>
                    <a
                      class="btn btn-sm btn-outline-secondary ms-1"
                      :href="cashflowUrl(account.id)"
                      target="_blank"
                      rel="noopener"
                      :title="__('Open in cash flow')"
                      :aria-label="__('Open in cash flow')"
                    >
                      <i class="fa-solid fa-chart-line"></i>
                    </a>
                    <button
                      type="button"
                      class="btn btn-sm btn-outline-secondary ms-1"
                      :title="__('Edit account')"
                      :aria-label="__('Edit account')"
                      @click="$refs.accountForm.show(account.id)"
                    >
                      <i class="fa-solid fa-pencil"></i>
                    </button>
                  </td>
                </tr>
                <tr v-if="expanded[account.id]">
                  <td></td>
                  <td colspan="4">
                    <template v-if="account.band">
                      <div
                        class="d-flex flex-wrap align-items-center gap-2 mt-1 mb-3"
                        data-testid="band-editor"
                      >
                        <div
                          v-for="field in bandFields(account)"
                          :key="field.key"
                          class="input-group input-group-sm w-auto"
                        >
                          <label
                            class="input-group-text"
                            :for="`band-${field.key}-${account.id}`"
                          >
                            {{ field.label }}
                          </label>
                          <input
                            :id="`band-${field.key}-${account.id}`"
                            v-model="drafts[account.id][field.key]"
                            type="number"
                            min="0"
                            step="any"
                            class="form-control cp-band-input"
                          />
                        </div>
                        <button
                          type="button"
                          class="btn btn-sm btn-primary"
                          :disabled="saving || !canSave(account)"
                          @click="saveBand(account)"
                        >
                          {{ __('Save') }}
                        </button>
                        <button
                          v-if="account.band.min !== null"
                          type="button"
                          class="btn btn-sm btn-link link-danger"
                          :disabled="saving"
                          @click="clearBand(account)"
                        >
                          {{
                            account.plan.credit_line
                              ? __('Clear credit limit')
                              : __('Clear band')
                          }}
                        </button>
                        <div class="small text-muted ms-lg-3">
                          <template v-if="account.band.proposed_min !== null">
                            {{ __('Proposal') }}:
                            {{
                              bandLabel(
                                account,
                                account.band.proposed_min,
                                account.band.proposed_max,
                              )
                            }}
                            <i
                              class="fa-solid fa-circle-info ms-1"
                              role="img"
                              :title="
                                account.plan.credit_line
                                  ? creditLineNote
                                  : bandNote
                              "
                              :aria-label="
                                account.plan.credit_line
                                  ? creditLineNote
                                  : bandNote
                              "
                            ></i>
                            <button
                              type="button"
                              class="btn btn-sm btn-link"
                              @click="useProposal(account)"
                            >
                              {{ __('Use proposal') }}
                            </button>
                          </template>
                          <template v-else>
                            {{ __('Not enough history for a proposal.') }}
                          </template>
                        </div>
                      </div>
                      <div
                        v-if="bandError"
                        class="small text-danger mb-3"
                        role="alert"
                      >
                        {{ bandError }}
                      </div>
                    </template>
                    <div class="table-responsive">
                      <table class="table table-sm table-borderless small mb-2">
                        <thead>
                          <tr class="text-muted border-bottom border-secondary">
                            <th>{{ __('Month') }}</th>
                            <th class="text-end">{{ __('Income') }}</th>
                            <th class="text-end">{{ __('Expense') }}</th>
                            <th class="text-end">{{ __('Investment') }}</th>
                            <th class="text-end">
                              {{ __('Allocated') }}
                              <info-popover
                                :subject="__('Allocated')"
                                :content="allocatedNote"
                              ></info-popover>
                            </th>
                            <th class="text-end">{{ __('Transfers') }}</th>
                            <th class="text-end">{{ __('Net') }}</th>
                            <th class="text-end">
                              {{ __('Recorded') }}
                              <info-popover
                                :subject="__('Recorded')"
                                :content="recordedNote"
                              ></info-popover>
                            </th>
                            <th class="text-end">{{ __('Balance') }}</th>
                            <th class="text-end">
                              {{ __('Top up / Invest') }}
                              <info-popover
                                :subject="__('Top up / Invest')"
                                :content="
                                  account.plan.credit_line
                                    ? overLimitNote
                                    : gapInvestNote
                                "
                              ></info-popover>
                            </th>
                          </tr>
                        </thead>
                        <tbody>
                          <tr
                            v-for="m in monthRows(account)"
                            :key="m.month"
                            :class="{
                              'text-body-secondary': m.past,
                              'border-top': m.current,
                            }"
                          >
                            <td>
                              {{ monthLabel(m.month) }}
                              <span
                                v-if="m.current"
                                class="badge text-bg-secondary ms-1"
                              >
                                {{ __('This month') }}
                              </span>
                            </td>
                            <td
                              v-for="line in lines"
                              :key="line"
                              class="text-end"
                              :class="{
                                'fst-italic': line === 'allocated',
                              }"
                            >
                              {{ money(m[line], account.currency) }}
                            </td>
                            <td
                              class="text-end fw-semibold"
                              :class="{ 'text-danger': m.balance_end < 0 }"
                            >
                              {{ money(m.balance_end, account.currency) }}
                            </td>
                            <!-- Missing for past months and without a verdict, 0 when the month adds nothing -->
                            <td
                              class="text-end"
                              :class="{
                                'text-danger': m.gap_or_invest < 0,
                                'text-success': m.gap_or_invest > 0,
                              }"
                              data-testid="gap-invest"
                            >
                              {{
                                m.gap_or_invest
                                  ? money(m.gap_or_invest, account.currency)
                                  : '–'
                              }}
                            </td>
                          </tr>
                        </tbody>
                      </table>
                    </div>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
        <div class="card-footer small text-muted d-flex flex-wrap gap-3">
          <span>
            <span class="cp-dot cp-dot-inline cp-dot-opening"></span>
            {{ __('Balance at month start') }}
          </span>
          <span>
            <span class="cp-dot cp-dot-inline bg-success"></span>
            {{ __('Forecast low') }}
          </span>
          <span>
            <span class="cp-dot cp-dot-inline cp-dot-sm bg-secondary"></span>
            {{ __('Forecast high') }}
          </span>
          <span>
            <span class="cp-band-key bg-primary"></span>
            {{ __('Band') }}
          </span>
        </div>
      </div>

      <details v-if="plan.allocation.length" class="card mb-3">
        <summary class="card-header">
          <span class="card-title fw-bold fs-6">{{
            __('Budgets without an account')
          }}</span>
        </summary>
        <div class="card-body">
          <p class="small text-muted">
            {{
              __(
                'Split across accounts by where these categories were spent or received over the last 12 complete months.',
              )
            }}
          </p>
          <div class="d-flex flex-wrap gap-3 small mb-3">
            <span v-for="item in allocationLegend" :key="item.key">
              <span class="badge me-1" :class="item.color">&nbsp;</span>
              {{ item.name }}
            </span>
          </div>
          <div ref="allocation">
            <div
              v-for="category in allocationBars"
              :key="category.id"
              class="row align-items-center g-2 mb-2"
            >
              <div class="col-sm-4 small text-truncate" :title="category.name">
                {{ category.name }}
              </div>
              <div class="col-sm-8">
                <div
                  class="progress-stacked"
                  role="group"
                  :aria-label="category.name"
                >
                  <div
                    v-for="part in category.parts"
                    :key="part.key"
                    class="progress"
                    role="progressbar"
                    :style="{ width: part.share * 100 + '%' }"
                    :aria-label="part.name"
                    :aria-valuenow="Math.round(part.share * 100)"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    data-coreui-toggle="tooltip"
                    data-coreui-placement="top"
                    :title="`${part.name}: ${percent(part.share)}`"
                  >
                    <div class="progress-bar" :class="part.color">
                      {{ part.share >= 0.1 ? percent(part.share) : '' }}
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </details>
    </template>

    <account-form
      ref="accountForm"
      :cash-plan-link="false"
      @saved="onAccountSaved"
    ></account-form>
  </div>
</template>

<script>
  import {
    __,
    applyAmChartsLocalization,
    AMCHARTS_NUMBER_FORMAT_DEFAULTS,
    toFormattedCurrency,
    toFormattedDate,
    toFormattedNumber,
  } from '@/shared/lib/i18n';
  import { initializeBootstrapTooltips } from '@/shared/lib/helpers';
  import { showSuccessToast } from '@/shared/lib/toast';
  import { loadPrefs, savePrefs } from '@/reports/budgetSuggestions';
  import AccountForm from '@/account/components/AccountForm.vue';
  import InfoPopover from '@/shared/ui/InfoPopover.vue';
  import { pollUntilReady } from '@/shared/lib/busyPoll';
  import { loadAmCharts } from '@/shared/lib/charts/loadAmCharts';
  import {
    applyAmChartsColorTheme,
    chartColors,
    COLOR_MODE_EVENT,
  } from '@/shared/lib/ui/amchartsColorTheme';

  // The chart lives outside Vue's reactivity
  import {
    VERDICT_LABELS,
    matchesVerdictFilter,
    toggleVerdictFilter,
    verdictLabels,
  } from '@/reports/verdictLabels';

  let chart = null;
  let am = null;

  export default {
    components: { AccountForm, InfoPopover },

    data() {
      return {
        months: 12,
        loading: true,
        busyMessage: null,
        error: null,
        plan: null,
        expanded: {},
        verdictFilter: ['reviewed'],
        drafts: {},
        saving: false,
        bandError: null,
        // Shared with the budget check on the budget chart page
        bias: loadPrefs().bias || 'neutral',
        chartKey: 'total',
        chartError: false,
        lines: [
          'income',
          'expense',
          'investment',
          'allocated',
          'transfers',
          'net',
          'recorded',
        ],
        recordedNote: __(
          'The part of the net already recorded as transactions: all of a past month, part of this month, normally nothing later.',
        ),
        bandNote: __(
          'Proposed minimum: the biggest dip below the start-of-month balance in most months. Proposed maximum: that plus a typical month of spending.',
        ),
        creditLineNote: __(
          'Proposed credit limit: the deepest debt in most months.',
        ),
        gapInvestNote: __(
          'Negative: the top-up needed in that month to stay at or above the minimum. Positive: the amount that becomes free to invest in that month, without a later month needing it. Each month shows only what is new, assuming you already followed the months before it.',
        ),
        overLimitNote: __(
          'The top-up needed in that month to stay within the credit limit. Each month shows only what is new, assuming you already followed the months before it.',
        ),
        allocatedNote: __(
          'Not in the cash flow report for this account: it is a share of budgets without an account.',
        ),
      };
    },

    computed: {
      // How each verdict label looks, on the badges and in the filter
      verdictStyles() {
        const neutral = 'text-bg-light border';
        return {
          gap: {
            label: __('Gap'),
            class: 'text-bg-danger',
            title: __('The balance is expected to go below zero.'),
          },
          over_limit: {
            label: __('Over limit'),
            class: 'text-bg-danger',
            title: __('The balance is expected to go below the credit limit.'),
          },
          below_buffer: {
            label: __('Below minimum'),
            class: 'text-bg-warning',
            title: __(
              'The balance stays above zero but is expected to fall below the minimum.',
            ),
          },
          within_band: {
            label: __('Within band'),
            class: neutral,
            title: __(
              'The lowest forecast balance is within the band: no top-up needed, nothing to invest.',
            ),
          },
          within_limit: {
            label: __('Within limit'),
            class: neutral,
            title: __(
              'The balance is expected to stay within the credit limit.',
            ),
          },
          safe_to_invest: {
            label: __('Safe to invest'),
            class: 'text-bg-success',
            title: __(
              'The forecast stays above the band. The amount is what can leave the account without falling below the maximum.',
            ),
          },
          provisional: {
            label: __('Provisional'),
            class: 'text-bg-secondary',
            title: __(
              'Provisional: nothing is saved yet, so the verdict uses the proposal.',
            ),
          },
          not_reviewed: {
            label: __('Not reviewed'),
            class: neutral,
            title: __(
              'Not reviewed: this account has no band and no verdict, and is left out of the totals. It still counts in the forecast and in the split of budgets without an account.',
            ),
          },
        };
      },

      verdictOptions() {
        const count = (key) =>
          this.plan.accounts.filter((a) => matchesVerdictFilter(a, [key]))
            .length;
        return [
          {
            key: 'reviewed',
            label: __('All reviewed'),
            class: 'text-bg-light border',
            count: count('reviewed'),
          },
          ...VERDICT_LABELS.map((key) => ({
            key,
            ...this.verdictStyles[key],
            count: count(key),
          })),
        ];
      },

      visibleAccounts() {
        return this.plan.accounts.filter((a) =>
          matchesVerdictFilter(a, this.verdictFilter),
        );
      },

      rangeBars() {
        return Object.fromEntries(
          this.plan.accounts
            .filter((a) => a.band && !a.plan.credit_line)
            .map((a) => [a.id, this.rangeBar(a)]),
        );
      },

      creditUsages() {
        return Object.fromEntries(
          this.plan.accounts
            .filter((a) => a.band && a.plan.credit_line)
            .map((a) => [a.id, this.creditUsage(a)]),
        );
      },

      proposedHint() {
        return __(
          "Proposed from the account's recorded history. Nothing is saved yet.",
        );
      },

      // One 100 % bar per category; every account keeps its colour across bars
      allocationBars() {
        const bars = new Map();
        for (const row of this.plan.allocation) {
          if (!bars.has(row.category_id)) {
            bars.set(row.category_id, {
              id: row.category_id,
              name: row.category_name,
              parts: [],
            });
          }
          bars.get(row.category_id).parts.push({
            key: row.account_id ?? 'none',
            name:
              row.account_id === null
                ? __('Not assigned')
                : this.accountName(row.account_id),
            share: row.share,
            color: this.allocationColor(row.account_id),
          });
        }
        return [...bars.values()];
      },

      allocationLegend() {
        const used = new Set(this.plan.allocation.map((r) => r.account_id));
        return [
          ...this.plan.accounts
            .filter((a) => used.has(a.id))
            .map((a) => ({
              key: a.id,
              name: a.name,
              color: this.allocationColor(a.id),
            })),
          ...(used.has(null)
            ? [
                {
                  key: 'none',
                  name: __('Not assigned'),
                  color: this.allocationColor(null),
                },
              ]
            : []),
        ];
      },

      // Below the band (gap) or above it (safe to invest, if there is a band to be above). A provisional gap counts only below zero, and
      // never for a credit line, where a negative balance is normal. Matches total.gap.
      outsideCount() {
        return this.plan.accounts.filter((a) => {
          const v = a.verdict;
          if (!v) {
            return false;
          }
          const gapCounts =
            v.type === 'gap' &&
            (!v.provisional ||
              (!a.plan.credit_line && v.below_zero_month !== null));
          const above =
            v.type === 'safe_to_invest' &&
            (a.band.max ?? a.band.proposed_max) !== null;
          return gapCounts || above;
        }).length;
      },
    },

    mounted() {
      // Downloads in parallel with the data. A failure is ignored here: drawChart() tries again.
      loadAmCharts().catch(() => {});
      this.load();
      document.addEventListener(COLOR_MODE_EVENT, this.drawChart);
    },

    beforeUnmount() {
      this.cancelPoll?.();
      document.removeEventListener(COLOR_MODE_EVENT, this.drawChart);
      chart?.dispose();
    },

    methods: {
      __,

      load() {
        this.cancelPoll?.();
        this.loading = true;
        this.error = null;
        this.busyMessage = null;

        this.cancelPoll = pollUntilReady(
          () =>
            window.axios
              .get(window.route('api.v1.reports.cash-plan'), {
                params: { months: this.months, bias: this.bias },
              })
              .then((response) => response.data),
          {
            onBusy: (message) => {
              this.busyMessage = message;
            },
            onReady: (data) => {
              this.plan = data;
              this.drafts = Object.fromEntries(
                data.accounts.map((a) => [
                  a.id,
                  {
                    min: a.band?.min ?? '',
                    max: a.band?.max ?? '',
                    limit: a.band?.min != null ? -a.band.min : '',
                  },
                ]),
              );
              this.loading = false;
              if (
                this.chartKey !== 'total' &&
                !data.accounts.some((a) => a.id === this.chartKey)
              ) {
                this.chartKey = 'total';
              }
              this.$nextTick(() => {
                this.drawChart();
                if (this.$refs.allocation) {
                  initializeBootstrapTooltips(this.$refs.allocation);
                }
              });
            },
            onError: (error) => {
              this.loading = false;
              this.error = __('Could not load the cash plan: :error', {
                error: error.response?.data?.message || error.message,
              });
            },
          },
        );
      },

      onVerdictToggle(key, event) {
        this.verdictFilter = toggleVerdictFilter(this.verdictFilter, key);
        // The default can't be switched off on its own; put the checkbox back
        event.target.checked = this.verdictFilter.includes(key);
      },

      verdictBadges(account) {
        return verdictLabels(account).map((key) => ({
          key,
          ...this.verdictStyles[key],
        }));
      },

      onBiasChange() {
        savePrefs({ ...loadPrefs(), bias: this.bias });
        this.load();
      },

      onAccountSaved() {
        showSuccessToast(__('Account updated'));
        this.load();
      },

      // The past months and the forecast in one list, with the same columns
      monthRows(account) {
        return [
          ...account.history.map((m) => ({ ...m, past: true })),
          ...account.months.map((m, i) => ({
            ...m,
            current: i === 0,
            gap_or_invest: account.verdict?.gap_or_invest?.[m.month],
          })),
        ];
      },

      // The inputs of the band editor; the keys are those of a draft
      bandFields(account) {
        return account.plan.credit_line
          ? [{ key: 'limit', label: __('Credit limit') }]
          : [
              { key: 'min', label: __('Minimum') },
              { key: 'max', label: __('Maximum') },
            ];
      },

      useProposal(account) {
        this.drafts[account.id] = {
          min: account.band.proposed_min,
          max: account.band.proposed_max,
          limit: -account.band.proposed_min,
        };
      },

      // Both values, with min <= max; for a credit line, a limit >= 0
      canSave(account) {
        if (account.plan.credit_line) {
          const { limit } = this.drafts[account.id];
          return limit !== '' && Number(limit) >= 0;
        }
        const { min, max } = this.drafts[account.id];
        if (min === '' && max === '') {
          return false;
        }
        return (
          min !== '' &&
          max !== '' &&
          Number(min) >= 0 &&
          Number(min) <= Number(max)
        );
      },

      saveBand(account) {
        const { min, max, limit } = this.drafts[account.id];
        // A credit line's band is [-limit, 0]
        return account.plan.credit_line
          ? this.patchBand(account, -Number(limit), 0)
          : this.patchBand(account, Number(min), Number(max));
      },

      clearBand(account) {
        return this.patchBand(account, null, null);
      },

      patchBand(account, min, max) {
        this.saving = true;
        this.bandError = null;
        return window.axios
          .patch(window.route('api.v1.accounts.cash-band', account.id), {
            min,
            max,
            // What the band was entered for; refused if the account has changed since
            currency_id: account.currency.id,
            credit_line: account.plan.credit_line,
          })
          .then(() => {
            this.saving = false;
            // Verdicts and totals depend on the band
            this.load();
          })
          .catch((error) => {
            this.saving = false;
            this.bandError = __('Could not save: :error', {
              error: error.response?.data?.message || error.message,
            });
          });
      },

      showOnChart(accountId) {
        this.chartKey = accountId;
        this.drawChart();
        this.$refs.chart?.scrollIntoView({ behavior: 'smooth' });
      },

      async drawChart() {
        if (this.chartError) {
          this.chartError = false;
          await this.$nextTick();
        }
        try {
          am = am || (await loadAmCharts());
          // The page may have been reloaded or left during the download
          if (this.plan && this.$refs.chart) {
            this.renderChart();
          }
        } catch (error) {
          console.error(error);
          chart?.dispose();
          chart = null;
          this.chartError = true;
        }
      },

      renderChart() {
        const { am4core, am4charts, am4themes_dark } = am;

        const account =
          this.chartKey === 'total'
            ? null
            : this.plan.accounts.find((a) => a.id === this.chartKey);
        const currency = account
          ? account.currency
          : this.plan.run.base_currency;
        const rows = account ? account.months : this.plan.total.months;

        chart?.dispose();
        applyAmChartsColorTheme(am4core, am4themes_dark);
        const colors = chartColors();
        chart = am4core.create(this.$refs.chart, am4charts.XYChart);
        applyAmChartsLocalization(
          chart,
          window.YAFFA.userSettings.locale,
          window.YAFFA.userSettings.language,
        );
        chart.numberFormatter.numberFormat = {
          ...AMCHARTS_NUMBER_FORMAT_DEFAULTS,
          style: 'currency',
          currency: currency.iso_code,
          currencyDisplay: 'narrowSymbol',
          minimumFractionDigits: 0,
        };
        chart.dateFormatter.intlLocales = window.YAFFA.userSettings.language;
        chart.dateFormatter.dateFormat = { year: 'numeric', month: 'long' };

        const dateAxis = chart.xAxes.push(new am4charts.DateAxis());
        dateAxis.dateFormats.setKey('month', {
          year: 'numeric',
          month: 'short',
        });
        const valueAxis = chart.yAxes.push(new am4charts.ValueAxis());
        const zero = valueAxis.axisRanges.create();
        zero.value = 0;
        zero.grid.strokeOpacity = 0.6;

        // The band, shaded; fainter while it is only the proposal
        const band = account?.band;
        const low = band?.min ?? band?.proposed_min ?? null;
        const high = band?.max ?? band?.proposed_max ?? null;
        if (low !== null && high !== null) {
          const shade = valueAxis.axisRanges.create();
          shade.value = low;
          shade.endValue = high;
          shade.axisFill.fill = am4core.color(colors.highlight);
          shade.axisFill.fillOpacity = band.min === null ? 0.15 : 0.3;
          shade.grid.strokeOpacity = 0;
        }

        const net = chart.series.push(new am4charts.ColumnSeries());
        net.dataFields.valueY = 'net';
        net.dataFields.dateX = 'month';
        net.name = __('Monthly change');
        net.tooltipText = '{dateX}: [b]{valueY}[/]';
        net.columns.template.strokeOpacity = 0;
        net.fill = am4core.color(colors.income);
        net.columns.template.fill = am4core.color(colors.income);
        net.columns.template.adapter.add('fill', (fill, target) =>
          target.dataItem && target.dataItem.valueY < 0
            ? am4core.color(colors.expense)
            : fill,
        );

        const balance = chart.series.push(new am4charts.LineSeries());
        balance.dataFields.valueY = 'balance_end';
        balance.dataFields.dateX = 'month';
        balance.name = __('Balance');
        balance.strokeWidth = 2;
        balance.stroke = am4core.color(colors.total);
        balance.fill = am4core.color(colors.total);
        balance.tooltipText = '{dateX}: [b]{valueY}[/]';

        chart.legend = new am4charts.Legend();
        chart.cursor = new am4charts.XYCursor();
        chart.data = rows.map((row) => ({
          month: row.month,
          net: row.net,
          balance_end: row.balance_end,
        }));
      },

      // A credit line's band is shown as its limit
      bandLabel(account, min, max) {
        return account.plan.credit_line
          ? __('Credit limit :limit', {
              limit: this.money(-min, account.currency),
            })
          : `${this.money(min, account.currency)} – ${this.money(max, account.currency)}`;
      },

      cashflowUrl(accountId) {
        return window.route('reports.cashflow', {
          withForecast: 1,
          ...(accountId ? { accountEntity: accountId } : {}),
        });
      },

      allocationColor(accountId) {
        if (accountId === null) {
          return 'bg-secondary';
        }
        const palette = [
          'bg-primary',
          'bg-info',
          'bg-success',
          'bg-warning',
          'bg-danger',
        ];
        const index = this.plan.accounts.findIndex((a) => a.id === accountId);
        return palette[index % palette.length];
      },

      accountName(id) {
        return this.plan.accounts.find((a) => a.id === id)?.name ?? id;
      },

      money(value, currency) {
        return toFormattedCurrency(
          value,
          window.YAFFA.userSettings.locale,
          currency,
        );
      },

      percent(fraction) {
        return toFormattedNumber(fraction, window.YAFFA.userSettings.locale, {
          style: 'percent',
          maximumFractionDigits: 1,
        });
      },

      // The buffer a gap is measured against, and whether the balance really goes negative
      bufferText(account) {
        const v = account.verdict;
        if (account.plan.credit_line) {
          return __('Credit limit :limit', {
            limit: this.money(-v.buffer, account.currency),
          });
        }
        const minimum = this.money(v.buffer, account.currency);
        return v.below_zero_month
          ? __('Minimum :minimum, below zero from :month', {
              minimum,
              month: this.monthLabel(v.below_zero_month),
            })
          : __('Minimum :minimum, the balance stays above zero', { minimum });
      },

      // The deadline is the first month below the buffer; the total is the deepest shortfall
      verdictText(account) {
        const v = account.verdict;
        const amount = (value) => this.money(value, account.currency);
        if (v.type === 'within_band') {
          // The low point is the buffer plus the headroom
          return __('Lowest balance :amount in :month', {
            amount: amount(v.buffer + v.amount),
            month: this.monthLabel(v.month),
          });
        }
        if (v.type !== 'gap') {
          return __(':amount, lowest in :month', {
            amount: amount(v.amount),
            month: this.monthLabel(v.month),
          });
        }
        if (!v.first_month || v.first_month === v.month) {
          return __('Top up :amount by :month', {
            amount: amount(v.amount),
            month: this.monthLabel(v.month),
          });
        }
        const params = {
          first: amount(v.first_amount),
          amount: amount(v.amount),
          month: this.monthLabel(v.month),
          first_month: this.monthLabel(v.first_month),
        };
        return v.first_month === this.plan.run.horizon.from
          ? __('Top up :first this month, :amount in total by :month', params)
          : __(
              'Top up :first by :first_month, :amount in total by :month',
              params,
            );
      },

      // A credit line's highest forecast debt as a part of its limit; null without a limit or forecast
      creditUsage(account) {
        const { min, proposed_min: proposed } = account.band;
        const limit = -(min ?? proposed);
        if ((min ?? proposed) === null || !account.months.length) {
          return null;
        }
        const low = account.months.reduce((a, b) =>
          b.balance_end < a.balance_end ? b : a,
        );
        const debt = Math.max(0, -low.balance_end);
        const over = debt > limit;
        return {
          width: over ? 100 : limit > 0 ? (debt / limit) * 100 : 0,
          // Striped and fainter while the limit is only the proposal, as for a band
          class: [
            over ? 'bg-danger' : 'bg-primary',
            min === null ? 'progress-bar-striped opacity-75' : '',
          ],
          label: __('Peak debt :debt of :limit in :month', {
            debt: this.money(debt, account.currency),
            limit: this.money(limit, account.currency),
            month: this.monthLabel(low.month),
          }),
        };
      },

      // Where the month-start balance, the forecast's low and high and the band sit on one scale
      rangeBar(account) {
        // No forecast months (the horizon is cut at the end date): the opening balance only
        const months = account.months.length
          ? account.months
          : [{ month: null, balance_end: account.current_balance }];
        const band = account.band;
        const stored = band.min !== null;
        const bandMin = stored ? band.min : band.proposed_min;
        const bandMax = stored ? band.max : band.proposed_max;
        const hasBand = bandMin !== null && bandMax !== null;
        const opening = account.current_balance;
        const lowMonth = months.reduce((a, b) =>
          b.balance_end < a.balance_end ? b : a,
        );
        const highMonth = months.reduce((a, b) =>
          b.balance_end > a.balance_end ? b : a,
        );

        const values = [opening, lowMonth.balance_end, highMonth.balance_end];
        if (hasBand) {
          values.push(bandMin, bandMax);
        }
        const rawLow = Math.min(...values);
        const rawHigh = Math.max(...values);
        const pad = (rawHigh - rawLow || Math.abs(rawHigh) || 1) * 0.06;
        const low = rawLow - pad;
        const span = rawHigh + pad - low;
        const at = (value) => Math.round(((value - low) / span) * 1000) / 10;
        const amount = (value) => this.money(value, account.currency);

        const verdict = account.verdict;
        let lowClass = 'bg-success';
        if (verdict?.type === 'gap') {
          lowClass = verdict.below_zero_month ? 'bg-danger' : 'bg-warning';
        }

        const bandTitle = hasBand
          ? `${__('Band')}: ${this.bandLabel(account, bandMin, bandMax)}`
          : null;
        return {
          label: `${__('Balance at month start')}: ${amount(opening)}; ${__('Forecast low')}: ${amount(lowMonth.balance_end)}; ${__('Forecast high')}: ${amount(highMonth.balance_end)}`,
          bandLeft: hasBand ? at(bandMin) : 0,
          band: hasBand
            ? {
                width: at(bandMax) - at(bandMin),
                title: bandTitle,
                // Solid when stored, striped and fainter while it is only the proposal
                class: [
                  band.outdated ? 'bg-warning' : 'bg-primary',
                  stored ? '' : 'progress-bar-striped opacity-75',
                ],
              }
            : null,
          zero: low < 0 && low + span > 0 ? at(0) : null,
          dots: [
            {
              key: 'high',
              left: at(highMonth.balance_end),
              class: 'cp-dot-sm bg-secondary',
              title: `${__('Forecast high')}: ${amount(highMonth.balance_end)}${highMonth.month ? ', ' + this.monthLabel(highMonth.month) : ''}`,
            },
            {
              key: 'low',
              left: at(lowMonth.balance_end),
              class: lowClass,
              title: `${__('Forecast low')}: ${amount(lowMonth.balance_end)}${lowMonth.month ? ', ' + this.monthLabel(lowMonth.month) : ''}`,
            },
            {
              key: 'opening',
              left: at(opening),
              class: 'cp-dot-opening',
              title: `${__('Balance at month start')}: ${amount(opening)}`,
            },
          ],
        };
      },

      monthLabel(month) {
        return toFormattedDate(
          month,
          window.YAFFA.userSettings.language,
          month,
          true,
          { year: 'numeric', month: 'short' },
        );
      },
    },
  };
</script>

<style scoped>
  /* Next to the settings, a figure needs only this much of a wide row */
  @media (min-width: 1200px) {
    .cp-score {
      max-width: 15rem;
    }
  }

  /* The band takes the free width; the name and the balance only what they need */
  .cp-col-account {
    width: 18rem;
  }

  .cp-col-band {
    width: 45%;
    min-width: 18rem;
  }

  .cp-range {
    position: relative;
    width: 100%;
    height: 22px;
  }

  .cp-range .progress {
    position: absolute;
    top: 5px;
    left: 0;
    right: 0;
    height: 12px;
  }

  .cp-band-input {
    width: 9rem;
  }

  .cp-usage {
    height: 12px;
  }

  .cp-zero {
    position: absolute;
    top: 0;
    bottom: 0;
    width: 1px;
    background: var(--cui-secondary-color);
  }

  .cp-dot {
    position: absolute;
    top: 50%;
    width: 14px;
    height: 14px;
    margin: -7px 0 0 -7px;
    border-radius: 50%;
    box-shadow: 0 0 0 2px var(--cui-body-bg);
  }

  .cp-dot-sm {
    width: 10px;
    height: 10px;
    margin: -5px 0 0 -5px;
  }

  .cp-dot-opening {
    background: var(--cui-emphasis-color);
  }

  /* The legend's dots sit in the text flow */
  .cp-dot-inline {
    position: static;
    display: inline-block;
    margin: 0 0.25rem 0 0;
    box-shadow: none;
  }

  .cp-band-key {
    display: inline-block;
    width: 1.25rem;
    height: 10px;
    margin-right: 0.25rem;
    border-radius: 5px;
  }
</style>
