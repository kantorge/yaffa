<template>
  <div>
    <div class="d-flex flex-wrap align-items-end gap-2 mb-3">
      <div>
        <label class="form-label mb-1" for="cashPlanMonths">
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
      <button
        type="button"
        class="btn btn-sm btn-primary"
        :disabled="loading"
        :title="__('Reload')"
        :aria-label="__('Reload')"
        @click="load"
      >
        <i class="fa fa-fw fa-refresh"></i>
      </button>
      <a
        class="btn btn-sm btn-outline-secondary ms-auto"
        :href="cashflowUrl(null)"
      >
        <i class="fa-solid fa-chart-line me-1"></i>
        {{ __('Open in cash flow') }}
      </a>
    </div>

    <div v-if="error" class="alert alert-danger">{{ error }}</div>
    <div v-else-if="loading" class="placeholder-glow">
      <span class="placeholder col-12" style="height: 300px"></span>
      <p v-if="busyMessage" class="text-muted small mt-2">
        {{ busyMessage }}
      </p>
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

      <div v-if="!plan.accounts.length" class="alert alert-info">
        {{ __('There are no active accounts to plan for.') }}
      </div>

      <div class="row g-3 mb-3">
        <div class="col-sm-4">
          <div class="card h-100">
            <div class="card-body">
              <div class="text-muted small">{{ __('Safe to invest') }}</div>
              <div class="fs-4 text-success">
                {{ money(plan.total.safe_to_invest, plan.run.base_currency) }}
              </div>
            </div>
          </div>
        </div>
        <div class="col-sm-4">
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
        <div class="col-sm-4">
          <div class="card h-100">
            <div class="card-body">
              <div class="text-muted small">
                {{ __('Accounts outside their band') }}
              </div>
              <div class="fs-4">{{ outsideCount }}</div>
            </div>
          </div>
        </div>
      </div>

      <div class="card mb-3">
        <div class="card-header d-flex align-items-center gap-2">
          <span class="card-title mb-0">{{ __('Projected balance') }}</span>
          <select
            v-model="chartKey"
            class="form-select form-select-sm w-auto ms-auto"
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
          <div ref="chart" style="width: 100%; height: 350px"></div>
        </div>
      </div>

      <div class="card mb-3">
        <div class="card-header">
          <span class="card-title mb-0">{{ __('Accounts') }}</span>
        </div>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead>
              <tr>
                <th></th>
                <th>{{ __('Account') }}</th>
                <th class="text-end">
                  {{ __('Current balance') }}
                  <i
                    class="fa-solid fa-circle-info text-muted"
                    :title="
                      __(
                        'At the start of this month, before the transactions recorded this month.',
                      )
                    "
                  ></i>
                </th>
                <th>{{ __('Band') }}</th>
                <th>{{ __('Verdict') }}</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <template v-for="account in plan.accounts" :key="account.id">
                <tr>
                  <td>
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
                  <td>{{ account.name }}</td>
                  <td class="text-end">
                    {{ money(account.current_balance, account.currency) }}
                  </td>
                  <td class="small">
                    <template v-if="account.band.min !== null">
                      {{ money(account.band.min, account.currency) }} –
                      {{ money(account.band.max, account.currency) }}
                      <span v-if="account.band.outdated" class="text-warning">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        {{ __('Band looks outdated') }}
                      </span>
                    </template>
                    <span
                      v-else-if="account.band.proposed_min !== null"
                      class="text-muted"
                    >
                      {{ __('Proposed') }}:
                      {{ money(account.band.proposed_min, account.currency) }} –
                      {{ money(account.band.proposed_max, account.currency) }}
                    </span>
                    <span v-else class="text-muted">{{
                      __('No band set')
                    }}</span>
                  </td>
                  <td>
                    <template v-if="account.verdict">
                      <span
                        v-if="account.verdict.type === 'gap'"
                        class="badge text-bg-danger"
                      >
                        {{ __('Gap') }}
                      </span>
                      <span v-else class="badge text-bg-success">
                        {{ __('Safe to invest') }}
                      </span>
                      <span
                        v-if="account.verdict.idle"
                        class="badge text-bg-warning ms-1"
                        :title="
                          __(
                            'Idle: the balance is above the maximum of the band.',
                          )
                        "
                      >
                        {{ __('Idle') }}
                      </span>
                      <span
                        v-if="account.verdict.provisional"
                        class="badge text-bg-secondary ms-1"
                        :title="
                          __(
                            'Provisional: no band is stored, so the verdict uses the proposal.',
                          )
                        "
                      >
                        {{ __('Provisional') }}
                      </span>
                      <span class="ms-2">
                        {{
                          account.verdict.type === 'gap'
                            ? __('Top up :amount by :month', {
                                amount: money(
                                  account.verdict.amount,
                                  account.currency,
                                ),
                                month: monthLabel(account.verdict.month),
                              })
                            : __(':amount, lowest in :month', {
                                amount: money(
                                  account.verdict.amount,
                                  account.currency,
                                ),
                                month: monthLabel(account.verdict.month),
                              })
                        }}
                      </span>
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
                      :title="__('Open in cash flow')"
                      :aria-label="__('Open in cash flow')"
                    >
                      <i class="fa-solid fa-chart-line"></i>
                    </a>
                  </td>
                </tr>
                <tr v-if="expanded[account.id]">
                  <td></td>
                  <td colspan="5">
                    <div class="d-flex flex-wrap align-items-end gap-2 mb-2">
                      <div>
                        <label
                          class="form-label small mb-0"
                          :for="`bandMin${account.id}`"
                        >
                          {{ __('Minimum') }}
                        </label>
                        <input
                          :id="`bandMin${account.id}`"
                          v-model="drafts[account.id].min"
                          type="number"
                          min="0"
                          step="any"
                          class="form-control form-control-sm"
                        />
                      </div>
                      <div>
                        <label
                          class="form-label small mb-0"
                          :for="`bandMax${account.id}`"
                        >
                          {{ __('Maximum') }}
                        </label>
                        <input
                          :id="`bandMax${account.id}`"
                          v-model="drafts[account.id].max"
                          type="number"
                          min="0"
                          step="any"
                          class="form-control form-control-sm"
                        />
                      </div>
                      <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary"
                        :disabled="account.band.proposed_min === null"
                        @click="useProposal(account)"
                      >
                        {{ __('Use proposal') }}
                      </button>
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
                        class="btn btn-sm btn-outline-danger"
                        :disabled="saving"
                        @click="clearBand(account)"
                      >
                        {{ __('Clear band') }}
                      </button>
                    </div>
                    <div
                      v-if="account.band.proposal_reason"
                      class="small text-muted mb-2"
                    >
                      {{ __('Not enough history to propose a band.') }}
                    </div>
                    <div v-if="bandError" class="small text-danger mb-2">
                      {{ bandError }}
                    </div>
                    <div class="table-responsive">
                      <table class="table table-sm table-borderless small mb-2">
                        <thead>
                          <tr class="text-muted">
                            <th>{{ __('Month') }}</th>
                            <th class="text-end">{{ __('Recorded') }}</th>
                            <th class="text-end">{{ __('Income') }}</th>
                            <th class="text-end">{{ __('Expense') }}</th>
                            <th class="text-end">{{ __('Investment') }}</th>
                            <th class="text-end">
                              {{ __('Allocated') }}
                              <i
                                class="fa-solid fa-circle-info"
                                :title="allocatedNote"
                              ></i>
                            </th>
                            <th class="text-end">{{ __('Transfers') }}</th>
                            <th class="text-end">{{ __('Net') }}</th>
                            <th class="text-end">{{ __('Balance') }}</th>
                          </tr>
                        </thead>
                        <tbody>
                          <tr v-for="m in account.months" :key="m.month">
                            <td>{{ monthLabel(m.month) }}</td>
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
      </div>

      <details v-if="plan.allocation.length" class="card mb-3">
        <summary class="card-header">
          {{ __('Budgets without an account') }}
        </summary>
        <div class="card-body">
          <p class="small text-muted">
            {{
              __(
                'Split across accounts by where these categories were spent or received over the last 12 complete months.',
              )
            }}
          </p>
          <table class="table table-sm small mb-0">
            <thead>
              <tr>
                <th>{{ __('Category') }}</th>
                <th>{{ __('Account') }}</th>
                <th class="text-end">{{ __('Share') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="row in plan.allocation"
                :key="`${row.category_id}-${row.account_id}`"
              >
                <td>{{ row.category_name }}</td>
                <td>
                  {{
                    row.account_id === null
                      ? __('Not assigned')
                      : accountName(row.account_id)
                  }}
                </td>
                <td class="text-end">{{ percent(row.share) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </details>
    </template>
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
  import { pollUntilReady } from '@/shared/lib/busyPoll';
  import { loadAmCharts } from '@/shared/lib/charts/loadAmCharts';
  import {
    applyAmChartsColorTheme,
    COLOR_MODE_EVENT,
  } from '@/shared/lib/ui/amchartsColorTheme';

  // The chart lives outside Vue's reactivity
  let chart = null;
  let am = null;

  export default {
    data() {
      return {
        months: 12,
        loading: true,
        busyMessage: null,
        error: null,
        plan: null,
        expanded: {},
        drafts: {},
        saving: false,
        bandError: null,
        chartKey: 'total',
        lines: [
          'recorded',
          'income',
          'expense',
          'investment',
          'allocated',
          'transfers',
          'net',
        ],
        allocatedNote: __(
          'Not in the cash flow report for this account: it is a share of budgets without an account.',
        ),
      };
    },

    computed: {
      // Below the band (gap) or above it (idle)
      outsideCount() {
        return this.plan.accounts.filter(
          (a) => a.verdict && (a.verdict.type === 'gap' || a.verdict.idle),
        ).length;
      },
    },

    mounted() {
      // Downloads in parallel with the data
      loadAmCharts();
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
                params: { months: this.months },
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
                  { min: a.band.min ?? '', max: a.band.max ?? '' },
                ]),
              );
              this.loading = false;
              if (
                this.chartKey !== 'total' &&
                !data.accounts.some((a) => a.id === this.chartKey)
              ) {
                this.chartKey = 'total';
              }
              this.$nextTick(this.drawChart);
            },
            onError: (error) => {
              this.loading = false;
              this.error = __('Failed to load the cash plan: :error', {
                error: error.response?.data?.message || error.message,
              });
            },
          },
        );
      },

      useProposal(account) {
        this.drafts[account.id] = {
          min: account.band.proposed_min,
          max: account.band.proposed_max,
        };
      },

      // Both values, with min <= max
      canSave(account) {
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
        const { min, max } = this.drafts[account.id];
        return this.patchBand(account, Number(min), Number(max));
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
          })
          .then(() => {
            this.saving = false;
            // Verdicts and totals depend on the band
            this.load();
          })
          .catch((error) => {
            this.saving = false;
            this.bandError = __('Failed to save the band: :error', {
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
        if (!this.plan || !this.$refs.chart) {
          return;
        }
        am = am || (await loadAmCharts());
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
          shade.axisFill.fill = am4core.color('#0d6efd');
          shade.axisFill.fillOpacity = band.min === null ? 0.06 : 0.14;
          shade.grid.strokeOpacity = 0;
        }

        const net = chart.series.push(new am4charts.ColumnSeries());
        net.dataFields.valueY = 'net';
        net.dataFields.dateX = 'month';
        net.name = __('Monthly change');
        net.tooltipText = '{dateX}: [b]{valueY}[/]';
        net.columns.template.strokeOpacity = 0;
        net.columns.template.fill = am4core.color('green');
        net.columns.template.adapter.add('fill', (fill, target) =>
          target.dataItem && target.dataItem.valueY < 0
            ? am4core.color('red')
            : fill,
        );

        const balance = chart.series.push(new am4charts.LineSeries());
        balance.dataFields.valueY = 'balance_end';
        balance.dataFields.dateX = 'month';
        balance.name = __('Balance');
        balance.strokeWidth = 2;
        balance.tooltipText = '{dateX}: [b]{valueY}[/]';

        chart.legend = new am4charts.Legend();
        chart.cursor = new am4charts.XYCursor();
        chart.data = rows.map((row) => ({
          month: row.month,
          net: row.net,
          balance_end: row.balance_end,
        }));
      },

      cashflowUrl(accountId) {
        return window.route('reports.cashflow', {
          withForecast: 1,
          ...(accountId ? { accountEntity: accountId } : {}),
        });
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
