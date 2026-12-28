// Chart components
import { loadAmCharts } from '@/shared/lib/charts/loadAmCharts';

// DataTables
import 'datatables.net-bs5';

// Generic helpers
import {
  applyAmChartsLocalization,
  AMCHARTS_NUMBER_FORMAT_DEFAULTS,
} from '@/shared/lib/i18n/amcharts';
import { __, getDataTablesLanguageOptions } from '@/shared/lib/i18n';
import * as dataTableHelpers from '@/shared/lib/datatable';
import {
  createRemoteSelect,
  setSelected,
  clearSelect,
} from '@/shared/lib/tom-select';
import {
  initializeBootstrapTooltips,
  scheduleCadenceText,
  getArrayParamFromUrl,
  toIsoDateString,
  parseIsoDate,
} from '@/shared/lib/helpers';
import * as toastHelpers from '@/shared/lib/toast';
import {
  applyAmChartsColorTheme,
  chartColors,
  COLOR_MODE_EVENT,
} from '@/shared/lib/ui/amchartsColorTheme';
import { confirmDelete } from '@/shared/lib/confirm';
import { createApp, h, reactive } from 'vue';
import BudgetForm from '@/reports/components/BudgetForm.vue';
import BudgetQuickView from '@/reports/components/BudgetQuickView.vue';
import BudgetSuggestions from '@/reports/components/BudgetSuggestions.vue';
import { computeMovingAverage } from '@/reports/movingAverage';
import { spreadBudget } from '@/reports/budgetSpread';
import { applyRecommended, indexSeries } from '@/reports/budgetSuggestions';
import {
  adjustMonthMap,
  adjustRows,
  getInflationAdjustment,
  loadInflationAdjusted,
} from '@/shared/lib/inflation';
import InflationSwitch from '@/shared/ui/reports/InflationSwitch.vue';
import { installRouteGlobal } from '@/shared/lib/vue/installRouteGlobal';

// Category tree
import 'jstree';
import 'jstree/src/themes/default/style.css';

const accountElement = document.getElementById('accountList');
const treeSelector = '#categoryTree';

const getSelectedCategoryIds = () =>
  $(treeSelector).jstree()
    ? $(treeSelector).jstree('get_checked').map(String)
    : [];

// FR-7: flatten the per-period budgetBreakdown arrays budgetChart() returns into one row per
// distinct contributing Budget row (a recurring budget appears in every period it lands in;
// the drill-down cares about "which budgets contribute," not "how many times"). When the same
// budget's amount differs across periods (FR-8 inflation), the most recent period's amount wins.
// FR-8: also tracks the earliest-period amount alongside the latest (existing 'amount'), so the
// drill-down can show both ends of the range when inflation makes them differ.
function buildBudgetBreakdownRows(rawData) {
  const byBudgetId = new Map();

  rawData.forEach(function (periodEntry) {
    (periodEntry.budgetBreakdown || []).forEach(function (row) {
      const existing = byBudgetId.get(row.budget_id);

      if (!existing) {
        byBudgetId.set(row.budget_id, {
          budget_id: row.budget_id,
          category_name: row.category_name,
          account_name: row.account_name,
          active: row.active,
          amount: row.amount,
          amountStart: row.amount,
          currency: row.currency,
          cadence: scheduleCadenceText(row.transaction_schedule),
          inflation: row.transaction_schedule?.inflation || null,
          // Open-ended rows sort as the latest end
          endDateSort: row.transaction_schedule?.end_date || '9999-12-31',
          periodDateStart: periodEntry.date,
          periodDate: periodEntry.date,
        });
        return;
      }

      if (periodEntry.date > existing.periodDate) {
        existing.amount = row.amount;
        existing.periodDate = periodEntry.date;
      }
      if (periodEntry.date < existing.periodDateStart) {
        existing.amountStart = row.amount;
        existing.periodDateStart = periodEntry.date;
      }
    });
  });

  return Array.from(byBudgetId.values());
}

// Same idea as buildBudgetBreakdownRows(), for the schedule-transaction side of the total
// (ReportApiController::budgetChart()'s scheduleBreakdown).
function buildScheduleBreakdownRows(rawData) {
  const byTransactionId = new Map();

  rawData.forEach(function (periodEntry) {
    (periodEntry.scheduleBreakdown || []).forEach(function (row) {
      const existing = byTransactionId.get(row.transaction_id);

      if (!existing) {
        byTransactionId.set(row.transaction_id, {
          transaction_id: row.transaction_id,
          category_names: (row.category_names || []).join(', '),
          amount: row.amount,
          amountStart: row.amount,
          currency: row.currency,
          cadence: scheduleCadenceText(row.transaction_schedule),
          inflation: row.transaction_schedule?.inflation || null,
          // Open-ended rows sort as the latest end
          endDateSort: row.transaction_schedule?.end_date || '9999-12-31',
          periodDateStart: periodEntry.date,
          periodDate: periodEntry.date,
        });
        return;
      }

      if (periodEntry.date > existing.periodDate) {
        existing.amount = row.amount;
        existing.periodDate = periodEntry.date;
      }
      if (periodEntry.date < existing.periodDateStart) {
        existing.amountStart = row.amount;
        existing.periodDateStart = periodEntry.date;
      }
    });
  });

  return Array.from(byTransactionId.values());
}

const elementRefreshButton = document.getElementById('reload');

// Open Find transactions for the clicked bar's period (per the current month/quarter/year
// grouping), using the same categories and account scope as the loaded chart
function openTransactionsForPeriod(start) {
  const months =
    { quarter: 3, year: 12 }[
      document.querySelector('input[name="chart_time_interval"]:checked')?.value
    ] || 1;
  const end = new Date(start.getFullYear(), start.getMonth() + months, 0);
  const params = {
    categories: getSelectedCategoryIds(),
    date_from: toIsoDateString(start),
    date_to: toIsoDateString(end),
  };
  if (
    $('input[name=table_filter_account_scope]:checked').val() === 'selected' &&
    accountElement.value
  ) {
    params.accounts = [accountElement.value];
  }

  window.open(window.route('reports.transactions', params), '_blank');
}

let chart,
  dateAxis,
  seriesActual,
  seriesForecast,
  seriesExpected,
  seriesMovingAverage,
  seriesRecommended,
  scrollbarX;

function initChart() {
  if (chart) chart.dispose();

  applyAmChartsColorTheme(am4core, am4themes_dark);
  am4core.useTheme(am4themes_animated);

  chart = am4core.create('chartdiv', am4charts.XYChart);
  window.chart = chart;
  applyAmChartsLocalization(
    chart,
    window.YAFFA.userSettings.locale,
    window.YAFFA.userSettings.language,
  );

  chart.numberFormatter.intlLocales = window.YAFFA.userSettings.locale;
  chart.numberFormatter.numberFormat = {
    ...AMCHARTS_NUMBER_FORMAT_DEFAULTS,
    style: 'currency',
    currency: window.YAFFA.userSettings.baseCurrency.iso_code,
    minimumFractionDigits: 0,
  };

  dateAxis = chart.xAxes.push(new am4charts.DateAxis());
  dateAxis.dataFields.category = 'period';
  dateAxis.baseInterval = {
    timeUnit: 'month',
    count: 1,
  };
  dateAxis.dateFormats.setKey('month', 'yyyy MMM');

  // Highlight the current month, mirroring the cash flow chart's own current-month marker.
  dateAxis.events.on('datavalidated', function (ev) {
    const axis = ev.target;
    const now = new Date();

    axis.axisRanges.clear();
    const range = axis.axisRanges.create();
    range.date = new Date(now.getFullYear(), now.getMonth(), 1);
    range.endDate = new Date(now.getFullYear(), now.getMonth() + 1, 0);
    range.axisFill.fill = am4core.color(chartColors().highlight);
    range.axisFill.fillOpacity = 0.3;
    range.grid.strokeOpacity = 0;
  });

  // This is not used later, so it is not assigned to a variable
  chart.yAxes.push(new am4charts.ValueAxis());

  // Consistent color pairing: "Actual" (fact) and "Actual trend" share one color family
  // (orange); "Scheduled" and "Budget + schedules" - both plan/projection series - share
  // another (blue), so the chart reads as two pairs rather than four unrelated colors.
  const colors = chartColors();
  const colorActual = am4core.color(colors.actual);
  const colorMovingAverage = am4core.color(colors.actualTrend);
  const colorForecastFill = am4core.color(colors.plannedFill);
  const colorForecastStroke = am4core.color(colors.planned);
  const colorRecommended = am4core.color(colors.recommended);

  seriesActual = chart.series.push(new am4charts.ColumnSeries());
  seriesActual.dataFields.valueY = 'actual';
  seriesActual.dataFields.dateX = 'date';
  seriesActual.name = __('Actual');
  seriesActual.tooltipText = '[bold]' + __('Actual') + ':[/] {valueY}';
  seriesActual.stacked = true;
  // Set on the series itself (not just columns.template) - the tooltip background derives its
  // color from the series' own fill/stroke, not from the column template, so setting only the
  // template leaves the tooltip on the theme's auto-assigned color instead of matching the bars.
  seriesActual.fill = colorActual;
  seriesActual.stroke = colorActual;
  seriesActual.columns.template.fill = colorActual;
  seriesActual.columns.template.stroke = colorActual;
  seriesActual.tooltip.getFillFromObject = false;
  seriesActual.tooltip.background.fill = colorActual;

  seriesMovingAverage = chart.series.push(new am4charts.LineSeries());
  seriesMovingAverage.strokeWidth = 3;
  // Draw above the column series regardless of creation order
  seriesMovingAverage.zIndex = 100;
  seriesMovingAverage.fill = colorMovingAverage;
  seriesMovingAverage.stroke = colorMovingAverage;
  seriesMovingAverage.dataFields.valueY = 'movingAverage';
  seriesMovingAverage.dataFields.dateX = 'date';
  seriesMovingAverage.name = __('Actual trend');
  seriesMovingAverage.tooltipText =
    '[bold]' + __('Actual trend') + ':[/] {valueY}';
  seriesMovingAverage.tooltip.getFillFromObject = false;
  seriesMovingAverage.tooltip.background.fill = colorMovingAverage;

  // The forecasted value of active scheduled transactions - stacked on top of "Actual" so the
  // two bars read as "so far + what's still expected this period." Lighter blue fill and a
  // dashed border distinguish it as a plan/forecast rather than recorded fact.
  seriesForecast = chart.series.push(new am4charts.ColumnSeries());
  seriesForecast.dataFields.valueY = 'forecast';
  seriesForecast.dataFields.dateX = 'date';
  seriesForecast.name = __('Scheduled');
  seriesForecast.tooltipText = '[bold]' + __('Scheduled') + ':[/] {valueY}';
  seriesForecast.stacked = true;
  seriesForecast.fill = colorForecastFill;
  seriesForecast.stroke = colorForecastStroke;
  seriesForecast.columns.template.fill = colorForecastFill;
  seriesForecast.columns.template.stroke = colorForecastStroke;
  seriesForecast.columns.template.strokeWidth = 1;
  seriesForecast.columns.template.strokeDasharray = '3,3';
  seriesForecast.tooltip.getFillFromObject = false;
  seriesForecast.tooltip.background.fill = colorForecastStroke;

  // Budgets and schedules add up: the forecast bars are not part of the budget but extend it,
  // so this line is the budget plus the schedules, i.e. the total expectation of the period.
  seriesExpected = chart.series.push(new am4charts.LineSeries());
  seriesExpected.strokeWidth = 3;
  seriesExpected.strokeDasharray = '8,4';
  seriesExpected.fill = colorForecastStroke;
  seriesExpected.stroke = colorForecastStroke;
  seriesExpected.dataFields.valueY = 'expected';
  seriesExpected.dataFields.dateX = 'date';
  seriesExpected.name = __('Budget + schedules');
  seriesExpected.tooltipText =
    '[bold]' +
    __('Budget + schedules') +
    ':[/] {valueY}\n' +
    __('Budget') +
    ': {budget}\n' +
    __('Scheduled') +
    ': {forecast}';
  seriesExpected.tooltip.getFillFromObject = false;
  seriesExpected.tooltip.background.fill = colorForecastStroke;

  // Budget suggestions: the expectation (budget plus forecast) with the open recommendations
  // applied. Only filled after a check of the same categories as the loaded chart.
  seriesRecommended = chart.series.push(new am4charts.LineSeries());
  seriesRecommended.strokeWidth = 3;
  seriesRecommended.strokeDasharray = '2,4';
  seriesRecommended.fill = colorRecommended;
  seriesRecommended.stroke = colorRecommended;
  seriesRecommended.dataFields.valueY = 'recommended';
  seriesRecommended.dataFields.dateX = 'date';
  seriesRecommended.name = __('Recommended budget');
  // Off until a recommendation is loaded (see updateChart)
  seriesRecommended.hidden = true;
  seriesRecommended.tooltipText =
    '[bold]' + __('Recommended budget') + ':[/] {valueY}';
  seriesRecommended.tooltip.getFillFromObject = false;
  seriesRecommended.tooltip.background.fill = colorRecommended;

  // amCharts picks a readable text colour only for tooltips which inherit their background
  [
    seriesActual,
    seriesMovingAverage,
    seriesForecast,
    seriesExpected,
    seriesRecommended,
  ].forEach(({ tooltip }) => {
    tooltip.label.fill = tooltip.background.fill.alternative;
  });

  // Actual bars open the matching transactions in a new tab, forecast bars jump to the
  // scheduled transactions table
  seriesActual.columns.template.cursorOverStyle =
    am4core.MouseCursorStyle.pointer;
  seriesActual.columns.template.events.on('hit', (ev) =>
    openTransactionsForPeriod(ev.target.dataItem.dataContext.date),
  );
  seriesForecast.columns.template.cursorOverStyle =
    am4core.MouseCursorStyle.pointer;
  seriesForecast.columns.template.events.on('hit', () =>
    document
      .getElementById('scheduleTable')
      .closest('.card')
      .scrollIntoView({ behavior: 'smooth' }),
  );

  scrollbarX = new am4charts.XYChartScrollbar();
  scrollbarX.series.push(seriesExpected);
  scrollbarX.series.push(seriesActual);
  scrollbarX.series.push(seriesForecast);
  scrollbarX.series.push(seriesMovingAverage);
  chart.scrollbarX = scrollbarX;

  chart.legend = new am4charts.Legend();
  chart.cursor = new am4charts.XYCursor();
}

// amCharts downloads while the report data is fetched; everything touching the chart waits for it
let am4core, am4charts, am4themes_animated, am4themes_dark;
const chartReady = loadAmCharts().then((amCharts) => {
  ({ am4core, am4charts, am4themes_animated, am4themes_dark } = amCharts);
  initChart();
});

// Set AmCharts zoom in functionality for button (set up once; dateAxis is module-level)
const btnZoomIn = document.getElementById('btnZoomIn');
if (btnZoomIn) {
  btnZoomIn.addEventListener('click', () =>
    chartReady.then(() => {
      // Zoom to current month +/- 13 months
      const currentDate = new Date();
      dateAxis.zoomToDates(
        new Date(currentDate.setMonth(currentDate.getMonth() - 13)),
        new Date(currentDate.setMonth(currentDate.getMonth() + 26)),
      );
    }),
  );
}

let rawData = [];
// Recommended-budget series from the last budget check: { key: sorted category ids, byMonth }.
// Shown only while the loaded chart covers exactly those categories.
let recommended = null;
let loadedCategoryKey = '';
let loadedAllAccounts = true;

const categoryKey = (ids) => ids.map(String).sort().join(',');

// Warns the user when the currently displayed chart no longer reflects the active filters
// (category/account/account-scope changed after the last successful load, without reloading).
const staleDataWarning = document.getElementById('stale-data-warning');
initializeBootstrapTooltips();
function markDataStale() {
  if (rawData.length > 0) {
    staleDataWarning.classList.remove('d-none');
  }
}
function markDataFresh() {
  staleDataWarning.classList.add('d-none');
}

const chartLoadingOverlay = document.getElementById('chart-loading-overlay');

let reloadData = function () {
  elementRefreshButton.disabled = true;
  chartLoadingOverlay.classList.remove('d-none');
  chartLoadingOverlay.classList.add('d-flex');
  const selectedCategories = $(treeSelector).jstree()
    ? $(treeSelector).jstree('get_checked', true)
    : [];

  const loadedScope = $('input[name=table_filter_account_scope]:checked').val();

  $.ajax({
    url: window.route('api.v1.reports.budget-chart'),
    timeout: 30000,
    data: {
      categories: selectedCategories.map((category) => category.id),
      accountSelection: $(
        'input[name=table_filter_account_scope]:checked',
      ).val(),
      accountEntity: accountElement.value,
    },
  })
    .fail(function (jqXHR, textStatus) {
      const message =
        textStatus === 'timeout'
          ? __(
              'Loading the budget chart timed out. Please try again with fewer categories, or try again later.',
            )
          : __('Could not load the budget chart: :error', {
              error: jqXHR.statusText || textStatus,
            });

      toastHelpers.showErrorToast(message);
    })
    .done(function (data) {
      markDataFresh();
      loadedCategoryKey = categoryKey(selectedCategories.map((c) => c.id));
      loadedAllAccounts = loadedScope === 'any';

      const chartData = Array.isArray(data) ? data : data.chartData || [];

      // Convert date strings to Date objects
      const parsedChartData = chartData.map(function (item) {
        item.date = parseIsoDate(item.period);
        return item;
      });

      // Store the raw data for later use
      rawData = parsedChartData.slice();

      // Determine the highest level of aggregation based on selected categories
      let aggregation = 'month';
      /**
       * @var {Object} category - Category object in JSTree format
       * @property {string} original - Original category object
       * @property {string} original.default_aggregation - Default aggregation of the category
       **/
      selectedCategories.some(function (category) {
        if (category.original.default_aggregation === 'quarter') {
          aggregation = 'quarter';
          return false;
        } else if (category.original.default_aggregation === 'year') {
          aggregation = 'year';
          return true;
        }
      });

      // Set the radio button based on the aggregation
      document.querySelector(
        'input[name="chart_time_interval"][value="' + aggregation + '"]',
      ).checked = true;

      // Update the chart
      updateChart(rawData);

      // FR-7: the drill-down tables are driven directly by budgetChart()'s own
      // contributing-rows data (budgetBreakdown/scheduleBreakdown) - no separate request.
      window.table.clear().rows.add(buildBudgetBreakdownRows(rawData)).draw();
      window.scheduleTable
        .clear()
        .rows.add(buildScheduleBreakdownRows(rawData))
        .draw();

      if (
        data.warnings &&
        data.warnings.currenciesWithoutRates &&
        data.warnings.currenciesWithoutRates.length > 0
      ) {
        const currencyList = data.warnings.currenciesWithoutRates
          .map((c) => `${c.name} (${c.iso_code})`)
          .join(', ');

        toastHelpers.showWarningToast(
          __('reports.cashflow.missingRatesWarningPrefix') +
            currencyList +
            '. ' +
            __('reports.cashflow.missingRatesWarningSuffix'),
        );
      }
    })
    .always(function () {
      elementRefreshButton.disabled = false;
      chartLoadingOverlay.classList.add('d-none');
      chartLoadingOverlay.classList.remove('d-flex');
    });
};

// Only the displayed values are adjusted: rawData, the detail tables and the budget suggestions
// always use the original amounts
const inflationState = reactive({
  adjusted: loadInflationAdjusted(),
  earliestYear: null,
});

// The switch hides itself without rates, its list must be hidden too
document
  .getElementById('inflationSwitch')
  .classList.toggle('d-none', !getInflationAdjustment());

createApp({
  render: () =>
    h(InflationSwitch, {
      modelValue: inflationState.adjusted,
      earliestYear: inflationState.earliestYear,
      'onUpdate:modelValue': (value) => {
        inflationState.adjusted = value;
        updateChart(rawData);
      },
    }),
}).mount('#inflationSwitch');

// The recommendation covers all accounts and the categories of the last check
function showsRecommended() {
  return (
    recommended !== null &&
    recommended.key === loadedCategoryKey &&
    loadedAllAccounts
  );
}

function updateChart(rawData) {
  if (!chart) {
    chartReady.then(() => updateChart(rawData));
    return;
  }

  const spreadNote = document.getElementById('budget-spread-note');

  if (rawData.length === 0) {
    spreadNote.classList.add('d-none');
    chart.data = [];
    chart.invalidateData();
    return;
  }

  const aggregation =
    document.querySelector('input[name="chart_time_interval"]:checked')
      ?.value || 'month';
  let data;

  // Budgets with a cadence longer than the view are spread over the months they cover
  const spreadResult = spreadBudget(
    rawData,
    { month: 1, quarter: 3, year: 12 }[aggregation],
  );
  rawData = spreadResult.rows;
  spreadNote.classList.toggle('d-none', !spreadResult.spread);

  // A category without budget or schedule has no rows after its last actual: add the months the
  // recommended line covers
  if (showsRecommended()) {
    const have = new Set(rawData.map((row) => row.period.slice(0, 7)));
    const extra = [...recommended.byMonth.keys()]
      .filter((month) => !have.has(month))
      .map((month) => ({
        period: month + '-01',
        date: parseIsoDate(month + '-01'),
        actual: 0,
        budget: 0,
        forecast: 0,
      }));
    rawData = rawData.concat(extra).sort((a, b) => a.date - b.date);
  }

  // Adjusted by month, after a budget is spread and before the months are grouped, so that every
  // month uses the inflation of its own year
  const inflation = inflationState.adjusted ? getInflationAdjustment() : null;
  inflationState.earliestYear = Number(rawData[0].period.slice(0, 4));
  rawData = adjustRows(rawData, ['actual', 'budget', 'forecast'], inflation);

  // Aggregate the data by quarter or year, based on user selection
  if (aggregation === 'quarter') {
    data = rawData.reduce((acc, item) => {
      const quarter = Math.floor(item.date.getMonth() / 3);
      const existingItem = acc.find(
        (acc_item) =>
          acc_item.date.getFullYear() === item.date.getFullYear() &&
          Math.floor(acc_item.date.getMonth() / 3) === quarter,
      );

      // Initialize keys if they do not exist
      if (typeof existingItem === 'undefined') {
        acc.push({
          date: new Date(item.date.getFullYear(), quarter * 3),
          period: item.date.getFullYear() + ' Q' + (quarter + 1),
          actual: item.actual,
          budget: item.budget,
          forecast: item.forecast,
        });
        return acc;
      }
      if (!existingItem.actual) existingItem.actual = 0;
      if (!existingItem.budget) existingItem.budget = 0;
      if (!existingItem.forecast) existingItem.forecast = 0;

      // At this point all months should be present, so we can safely sum the values
      existingItem.actual += item.actual;
      existingItem.budget += item.budget;
      existingItem.forecast += item.forecast;

      return acc;
    }, []);

    // Add missing quarters to the data
    const minDate = data[0].date;
    const maxDate = data[data.length - 1].date;
    let currentDate = new Date(minDate);
    while (currentDate < maxDate) {
      if (
        !data.find(
          (item) =>
            item.date.getFullYear() === currentDate.getFullYear() &&
            Math.floor(item.date.getMonth() / 3) ===
              Math.floor(currentDate.getMonth() / 3),
        )
      ) {
        data.push({
          date: new Date(currentDate),
          period:
            currentDate.getFullYear() +
            ' Q' +
            (Math.floor(currentDate.getMonth() / 3) + 1),
          actual: null,
          budget: 0,
          forecast: 0,
        });
      }
      currentDate.setMonth(currentDate.getMonth() + 3);
    }

    // Change the date axis base interval based on the aggregation
    dateAxis.baseInterval = {
      timeUnit: 'month',
      count: 3,
    };
  } else if (aggregation === 'year') {
    data = rawData.reduce((acc, item) => {
      const existingItem = acc.find(
        (acc_item) => acc_item.date.getFullYear() === item.date.getFullYear(),
      );

      // Initialize keys if they do not exist
      if (typeof existingItem === 'undefined') {
        acc.push({
          date: new Date(item.date.getFullYear(), 0),
          period: item.date.getFullYear().toString(),
          actual: item.actual,
          budget: item.budget,
          forecast: item.forecast,
        });
        return acc;
      }
      if (!existingItem.actual) existingItem.actual = 0;
      if (!existingItem.budget) existingItem.budget = 0;
      if (!existingItem.forecast) existingItem.forecast = 0;

      // At this point all months should be present, so we can safely sum the values
      existingItem.actual += item.actual;
      existingItem.budget += item.budget;
      existingItem.forecast += item.forecast;

      return acc;
    }, []);

    // Add missing years to the data
    const minDate = data[0].date;
    const maxDate = data[data.length - 1].date;
    let currentDate = new Date(minDate);
    while (currentDate < maxDate) {
      if (
        !data.find(
          (item) => item.date.getFullYear() === currentDate.getFullYear(),
        )
      ) {
        data.push({
          date: new Date(currentDate),
          period: currentDate.getFullYear().toString(),
          actual: null,
          budget: 0,
          forecast: 0,
        });
      }
      currentDate.setFullYear(currentDate.getFullYear() + 1);
    }

    // Change the date axis base interval based on the aggregation
    dateAxis.baseInterval = {
      timeUnit: 'year',
      count: 1,
    };
  } else {
    data = rawData.slice();

    // Add the missing months to the data
    const minDate = data[0].date;
    const maxDate = data[data.length - 1].date;
    let currentDate = new Date(minDate);
    while (currentDate < maxDate) {
      if (
        !data.find(
          (item) =>
            item.date.getFullYear() === currentDate.getFullYear() &&
            item.date.getMonth() === currentDate.getMonth() &&
            item.date.getDate() === currentDate.getDate(),
        )
      ) {
        data.push({
          date: new Date(currentDate),
          period: toIsoDateString(currentDate).slice(0, 7),
          actual: null,
          budget: 0,
          forecast: 0,
        });
      }
      currentDate.setMonth(currentDate.getMonth() + 1);
    }

    // Change the date axis base interval based on the aggregation
    dateAxis.baseInterval = {
      timeUnit: 'month',
      count: 1,
    };
  }

  // Sort the data by date
  data.sort((a, b) => a.date - b.date);

  // Add moving average (knowing that data is ordered)
  data = computeMovingAverage(data, aggregation);
  // Month rows are shared with rawData: drop values of an earlier recommendation
  data.forEach((row) => {
    delete row.recommended;
    const expected = (row.budget || 0) + (row.forecast || 0);
    row.expected = expected === 0 ? null : expected;
  });
  if (showsRecommended()) {
    applyRecommended(
      data,
      aggregation,
      rawData,
      adjustMonthMap(recommended.byMonth, inflation),
    );
  }

  // Update the chart settings
  chart.data = data;
  chart.invalidateData();
  // Always show the whole range of the new data (the earlier zoom could hide the added months)
  const hasRecommended = data.some((row) => row.recommended !== undefined);
  chart.events.once('datavalidated', () => {
    if (hasRecommended) {
      seriesRecommended.show(0);
    } else {
      seriesRecommended.hide(0);
    }
    dateAxis.zoom({ start: 0, end: 1 }, true, true);
    chart.yAxes.getIndex(0).zoom({ start: 0, end: 1 }, true, true);
  });
}

// Attach event listener to refresh button
elementRefreshButton.addEventListener('click', reloadData);

// Attach event listener to time interval radio buttons to redraw the chart using the already loaded data
document
  .querySelectorAll('input[name="chart_time_interval"]')
  .forEach(function (element) {
    element.addEventListener('change', function () {
      updateChart(rawData);
    });
  });

const tableSelector = '#table';
const scheduleTableSelector = '#scheduleTable';

// Vue app hosting the Budget edit modal (reused from the schedules report page) and the
// read-only budget quick-view modal - a separate DOM subtree from #table, so unlike
// schedules.js there's no ordering constraint against DataTables.init().
const budgetFormApp = createApp({
  components: {
    BudgetForm,
    BudgetQuickView,
  },
  methods: {
    showEditBudgetModal(budgetId) {
      this.$refs.budgetFormEdit.show(budgetId);
    },
    showReplaceBudgetModal(budgetId, prefill = null) {
      this.$refs.budgetFormReplace.show(budgetId, prefill);
    },
    showNewBudgetModal(prefill = null) {
      this.$refs.budgetFormNew.show(null, prefill);
    },
    showBudgetQuickView(budgetId) {
      fetch(route('api.v1.budgets.show', { budget: budgetId }))
        .then((response) => (response.ok ? response.json() : null))
        .then((data) => {
          if (data) {
            this.$refs.budgetQuickView.show(data);
          }
        });
    },
    onBudgetSaved(budget) {
      toastHelpers.showSuccessToast(__('Budget saved'));
      dropAppliedSuggestion(budget);
      // A Budget's own amount/period/account feeds directly into the chart's aggregate
      // totals, so only a full reload (not a local row patch) keeps both the chart and
      // this breakdown table correct.
      reloadData();
    },
    onNewBudgetSaved(budget) {
      const selectedCategoryIds = getSelectedCategoryIds();
      dropAppliedSuggestion(budget);

      // A budget created for a category outside the current selection wouldn't show up in
      // this chart anyway - warn instead of silently reloading data that won't change.
      if (
        selectedCategoryIds.length > 0 &&
        !selectedCategoryIds.includes(String(budget.category_id))
      ) {
        toastHelpers.showWarningToast(
          __(
            "The new budget's category is not part of the current selection, so the chart was not refreshed.",
          ),
        );
        return;
      }

      toastHelpers.showSuccessToast(__('Budget saved'));
      if (selectedCategoryIds.length > 0) {
        reloadData();
      }
    },
  },
});
installRouteGlobal(budgetFormApp);
const budgetForm = budgetFormApp.mount('#budgetChartFormApp');

// Once the budget of the recommendation being applied is saved, the recommendation is done and
// the recommended line (which assumed it unapplied) is stale.
function dropAppliedSuggestion(budget) {
  if (suggestionsPanel.markApplied(budget?.category_id)) {
    recommended = null;
  }
}

// Badge on the chart while the (slower) recommended series is still being calculated
function setRecommendationStatus(state) {
  const badge = document.getElementById('recommendation-status');
  const failed = state === 'failed';
  badge.classList.toggle('d-none', state === 'done');
  badge.classList.toggle('text-bg-primary', !failed);
  badge.classList.toggle('text-bg-warning', failed);
  badge.replaceChildren();
  if (!failed) {
    const spinner = document.createElement('span');
    spinner.className = 'spinner-border spinner-border-sm me-2';
    spinner.setAttribute('aria-hidden', 'true');
    badge.append(spinner);
  }
  badge.append(failed ? badge.dataset.failedText : badge.dataset.loadingText);
}

// Budget check panel (its own Vue island above the chart)
const suggestionsApp = createApp(BudgetSuggestions, {
  getSelectedCategoryIds,
  getDefaultAggregation: (id) =>
    $(treeSelector).jstree(true)?.get_node(String(id))?.original
      ?.default_aggregation,
  onSeriesState: (state) => setRecommendationStatus(state),
  onResult: ({ series, categoryIds, reload }) => {
    setRecommendationStatus('done');
    recommended =
      series && categoryIds
        ? { key: categoryKey(categoryIds), byMonth: indexSeries(series) }
        : null;
    if (reload) {
      // The check covers all accounts, so the chart is loaded for the same categories and scope
      showAllAccounts();
      rebuildUrl();
      reloadData();
    } else if (rawData.length > 0) {
      updateChart(rawData);
    }
  },
  onFocusCategory: (categoryId) => {
    // Show only this category on the chart, with its recommended series
    $(treeSelector).jstree('uncheck_all');
    $(treeSelector).jstree('check_node', String(categoryId));
    showAllAccounts();
    rebuildUrl();
    reloadData();
    suggestionsPanel.loadSeries();
    document
      .getElementById('chartdiv')
      .scrollIntoView({ behavior: 'smooth', block: 'center' });
  },
  onApply: ({ budgetId, prefill }) => {
    if (budgetId !== null) {
      budgetForm.showReplaceBudgetModal(budgetId, prefill);
    } else {
      budgetForm.showNewBudgetModal(prefill);
    }
  },
});
installRouteGlobal(suggestionsApp);
const suggestionsPanel = suggestionsApp.mount('#budgetSuggestionsApp');

function confirmAndDelete(routeName, routeParams, id) {
  confirmDelete(__('Are you sure you want to delete this item?'), {
    confirmButtonText: __('Delete'),
  }).then((result) => {
    if (!result.isConfirmed) {
      return;
    }

    window.axios
      .delete(window.route(routeName, routeParams))
      .then(function () {
        toastHelpers.showSuccessToast(__('Deleted (#:id)', { id }));
        reloadData();
      })
      .catch(function (error) {
        toastHelpers.showErrorToast(
          __('Could not delete (#:id): :error', {
            id,
            error: error.response?.data?.message || error.message,
          }),
        );
      });
  });
}

function deleteBudget(budgetId) {
  confirmAndDelete('api.v1.budgets.destroy', { budget: budgetId }, budgetId);
}

function amountColumn() {
  return {
    data: 'amount',
    title: __('Amount'),
    className: 'dt-nowrap',
    type: 'num',
    render: function (data, type, row) {
      if (type !== 'display') {
        return data;
      }

      const end = dataTableHelpers.toFormattedCurrency(
        type,
        data,
        window.YAFFA.userSettings.locale,
        row.currency,
      );

      // FR-8: when inflation compounds the amount across periods, show both the starting
      // and ending value instead of only the most recent (already-inflated) occurrence.
      if (!row.inflation || row.amountStart === data) {
        return end;
      }

      const start = dataTableHelpers.toFormattedCurrency(
        type,
        row.amountStart,
        window.YAFFA.userSettings.locale,
        row.currency,
      );

      return start + ' &rarr; ' + end;
    },
  };
}

// FR-7: a breakdown of the standalone Budget rows contributing to the chart - populated
// directly from budgetChart()'s own response (see buildBudgetBreakdownRows() / reloadData())
// rather than a separate request. View/edit/replace/delete are offered (via BudgetApiController
// routes) - a Budget row has no schedule to enter/skip and no linked transaction to clone.
window.table = $(tableSelector).DataTable({
  language: getDataTablesLanguageOptions() || undefined,
  data: [],
  columns: [
    {
      data: 'category_name',
      title: __('Category'),
    },
    {
      data: 'account_name',
      title: __('Account'),
      render: function (data, type) {
        if (data) {
          return data;
        }
        // A span, not a class on the td: the table's own cell color rule outranks .not-set
        return type === 'display'
          ? '<span class="not-set">' + __('No account') + '</span>'
          : __('No account');
      },
    },
    amountColumn(),
    {
      data: 'cadence',
      title: __('Cadence'),
    },
    {
      data: 'active',
      title: __('Active'),
      className: 'text-center',
      render: dataTableHelpers.booleanToTableIcon,
    },
    { data: 'endDateSort', visible: false },
    {
      data: 'budget_id',
      title: __('Actions'),
      orderable: false,
      className: 'text-center dt-nowrap',
      render: function (budgetId) {
        return `
                    <button class="btn btn-xs btn-success" data-view-budget="${budgetId}" type="button" title="${__('Quick view')}">
                        <i class="fa fa-fw fa-eye"></i>
                    </button>
                    <button class="btn btn-xs btn-primary" data-edit-budget="${budgetId}" type="button" title="${__('Edit')}">
                        <i class="fa fa-fw fa-edit"></i>
                    </button>
                    <button class="btn btn-xs btn-primary" data-replace-budget="${budgetId}" type="button" title="${__('Edit and create new budget period')}">
                        <i class="fa fa-fw fa-calendar"></i>
                    </button>
                    <button class="btn btn-xs btn-danger" data-delete-budget="${budgetId}" type="button" title="${__('Delete')}">
                        <i class="fa fa-fw fa-trash"></i>
                    </button>
                `;
      },
    },
  ],
  order: [
    [4, 'desc'],
    [5, 'desc'],
  ],
  deferRender: true,
  scrollY: '400px',
  scrollCollapse: true,
  stateSave: false,
  processing: true,
  paging: false,
});

$(tableSelector).on('click', '[data-view-budget]', function () {
  budgetForm.showBudgetQuickView(Number(this.dataset.viewBudget));
});

$(tableSelector).on('click', '[data-edit-budget]', function () {
  budgetForm.showEditBudgetModal(Number(this.dataset.editBudget));
});

$(tableSelector).on('click', '[data-replace-budget]', function () {
  budgetForm.showReplaceBudgetModal(Number(this.dataset.replaceBudget));
});

$(tableSelector).on('click', '[data-delete-budget]', function () {
  deleteBudget(Number(this.dataset.deleteBudget));
});

document
  .getElementById('button-new-budget')
  .addEventListener('click', function () {
    budgetForm.showNewBudgetModal();
  });

function deleteScheduleTransaction(transactionId) {
  confirmAndDelete(
    'api.v1.transactions.destroy',
    { transaction: transactionId },
    transactionId,
  );
}

// Same idea as the budgets table above, for the schedule-transaction side of the total
// (ReportApiController::budgetChart()'s scheduleBreakdown). A schedule row has a real linked
// transaction, so it offers edit/replace/delete (mirroring the schedules report's context
// menu) rather than the budgets table's view/edit/delete.
window.scheduleTable = $(scheduleTableSelector).DataTable({
  language: getDataTablesLanguageOptions() || undefined,
  data: [],
  columns: [
    {
      data: 'category_names',
      title: __('Categories'),
    },
    amountColumn(),
    {
      data: 'cadence',
      title: __('Cadence'),
    },
    {
      data: 'transaction_id',
      title: __('Actions'),
      orderable: false,
      className: 'text-center dt-nowrap',
      render: function (transactionId) {
        return `
                    <a class="btn btn-xs btn-primary" href="${window.route('transaction.open', { transaction: transactionId, action: 'edit', callback: 'back' })}" title="${__('Edit transaction')}">
                        <i class="fa fa-fw fa-edit"></i>
                    </a>
                    <a class="btn btn-xs btn-primary" href="${window.route('transaction.open', { transaction: transactionId, action: 'replace' })}" title="${__('Edit and create new schedule')}">
                        <i class="fa fa-fw fa-calendar"></i>
                    </a>
                    <button class="btn btn-xs btn-danger" data-delete-transaction="${transactionId}" type="button" title="${__('Delete')}">
                        <i class="fa fa-fw fa-trash"></i>
                    </button>
                `;
      },
    },
  ],
  order: [[0, 'asc']],
  deferRender: true,
  scrollY: '400px',
  scrollCollapse: true,
  stateSave: false,
  processing: true,
  paging: false,
});

$(scheduleTableSelector).on('click', '[data-delete-transaction]', function () {
  deleteScheduleTransaction(Number(this.dataset.deleteTransaction));
});

// One search field drives both tables (matches the account list page's search pattern/behavior).
dataTableHelpers.initializeStandardExternalSearch(window.table);
dataTableHelpers.initializeStandardExternalSearch(window.scheduleTable);

// Initialize an object which checks if preset filters are populated.
// This is used to trigger initial chart and table content.
let presetFilters = {
  categories: {},
  account: undefined,
  ready: function () {
    for (let key in presetFilters.categories) {
      if (presetFilters.categories[key] === false) {
        return false;
      }
    }

    return presetFilters.account !== false;
  },
};

/** @var {URLSearchParams} searchParams URL search parameters */
const searchParams = new URLSearchParams(window.location.search);
/** @var {Array} presetCategories Array of initially selected category IDs */
const presetCategories = getArrayParamFromUrl(searchParams, 'categories').map(
  (category) => parseInt(category),
);
presetCategories.forEach(
  (category) => (presetFilters.categories[category] = false),
);

/** @var {number} presetAccount ID of initially selected account */
const presetAccount = searchParams.has('accountEntity')
  ? parseInt(searchParams.get('accountEntity'))
  : undefined;
if (typeof presetAccount !== 'undefined') {
  presetFilters.account = false;
}

// Update URL params based on JS Tree selection
let rebuildUrl = function () {
  // Any filter change (category, account, or the two callers below) invalidates the
  // currently displayed chart until the user reloads.
  markDataStale();

  let url = new URL(window.location.origin + window.location.pathname);

  // Accounts
  if (accountElement.value) {
    url.searchParams.append('accountEntity', accountElement.value);
  }

  // Categories
  $(treeSelector)
    .jstree('get_checked')
    .forEach((category) => url.searchParams.append('categories[]', category));

  // Update the URL
  window.history.pushState('', '', url.toString());

  // Finally, adjust reload button availability: at least one category must be checked, and
  // if the account scope is restricted to a single account, one must be selected
  const accountScopeRequiresSelection =
    $('input[name=table_filter_account_scope]:checked').val() === 'selected';
  elementRefreshButton.disabled =
    $(treeSelector).jstree('get_checked').length === 0 ||
    (accountScopeRequiresSelection && !accountElement.value);
};

// Initialize category tree view
$(treeSelector)
  .jstree({
    core: {
      data: function (_obj, callback) {
        fetch('/api/v1/categories?withInactive=1&q=*')
          .then((response) => response.json())
          .then((data) => {
            /**
             * category represents an instance of a category model
             * @var {Object} category
             * @property {number} id
             * @property {number} parent_id - ID of the parent category, or null if it is a root category
             */
            let categories = data.map(function (category) {
              // Mark this preset item as ready, if it is preset
              if (presetFilters.categories[category.id] !== undefined) {
                presetFilters.categories[category.id] = true;
              }

              return {
                id: category.id,
                parent: category.parent_id || '#',
                default_aggregation: category.default_aggregation,
                text: category.active
                  ? category.name
                  : '<span class="text-muted" title="' +
                    __('Inactive') +
                    '">' +
                    category.name +
                    '</span>',
                full_name: category.full_name,
                state: {
                  selected: presetCategories.includes(category.id),
                },
              };
            });
            callback.call(this, categories);
          });
      },
      themes: {
        dots: false,
        icons: false,
      },
    },
    plugins: ['checkbox'],
    checkbox: {
      keep_selected_style: false,
    },
  })
  .on('select_node.jstree', rebuildUrl)
  .on('deselect_node.jstree', rebuildUrl)
  .on('ready.jstree', function () {
    if ($(treeSelector).jstree('get_checked').length > 0) {
      if (presetFilters.ready()) {
        reloadData();
      }
    } else {
      elementRefreshButton.disabled = true;
    }
  });

// Account filter
const accountSelect = createRemoteSelect(accountElement, {
  url: '/api/v1/accounts',
  params: (term) => ({ q: term || undefined, withInactive: true }),
  mapResult: (account) => ({ id: account.id, text: account.name }),
  placeholder: __('Select account'),
  // onChange, not onSelect: Tom Select fires item_add before it updates the <select> value
  onChange: rebuildUrl,
});

// Default account
if (typeof presetAccount !== 'undefined') {
  window.axios.get('/api/v1/accounts/' + presetAccount).then(({ data }) => {
    setSelected(accountSelect, { id: data.id, text: data.name });

    presetFilters.account = true;

    // Initial data for the preset account, if other preset filters are ready
    if (
      presetFilters.ready() &&
      $(treeSelector).jstree('get_checked').length > 0
    ) {
      reloadData();
    }
  });
} else {
  // Initial data for the preset account, if other preset filters are ready
  if (
    presetFilters.ready() &&
    $(treeSelector).jstree('get_checked').length > 0
  ) {
    reloadData();
  }
}

// Select all button function
document.getElementById('all').addEventListener('click', function () {
  $(treeSelector).jstree('check_all');
  rebuildUrl();
});

// Clear button function
document.getElementById('clear').addEventListener('click', function () {
  $(treeSelector).jstree('uncheck_all');
  rebuildUrl();
});

// The budget check always covers all accounts: the chart must use the same scope
function showAllAccounts() {
  document.getElementById('table_filter_account_scope_any').checked = true;
  accountSelect.disable();
  clearSelect(accountSelect, { silent: true });
}

// Account type switch
$('input[name=table_filter_account_scope]').on('change', function () {
  // Only selected items are needed, so we need to enable the account selector
  // If the account selector is disabled, we need to clear the account filter
  if (this.value === 'selected') {
    accountSelect.enable();
  } else {
    accountSelect.disable();
    clearSelect(accountSelect, { silent: true });
  }

  rebuildUrl();
});

// Set initial state of account selector
if ($('input[name=table_filter_account_scope]:checked').val() !== 'selected') {
  accountSelect.disable();
}

document.addEventListener(COLOR_MODE_EVENT, async () => {
  await chartReady;
  initChart();
  if (rawData && rawData.length > 0) {
    updateChart(rawData);
  }
});
