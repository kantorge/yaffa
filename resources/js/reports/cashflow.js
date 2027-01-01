import { loadAmCharts } from '@/shared/lib/charts/loadAmCharts';
import {
  applyAmChartsLocalization,
  AMCHARTS_NUMBER_FORMAT_DEFAULTS,
} from '@/shared/lib/i18n/amcharts';

import { __ } from '@/shared/lib/i18n';
import { createRemoteSelect, setSelected } from '@/shared/lib/tom-select';

import * as toastHelpers from '@/shared/lib/toast';
import {
  applyAmChartsColorTheme,
  chartColors,
  COLOR_MODE_EVENT,
} from '@/shared/lib/ui/amchartsColorTheme';
import { initializeTwoColumnLeftControlPanelToggle } from '@/shared/lib/ui/leftControlPanelToggle';
import { pollUntilReady } from '@/shared/lib/busyPoll';

$(document).ready(function () {
  initializeTwoColumnLeftControlPanelToggle({
    leftControlPanelSelector: '#cashflowLeftControlPanel',
    mainContentSelector: '#cashflowMainContent',
    toggleButtonSelector: '#toggleCashflowLeftControlPanelButton',
  });
});

window.chartData = [];
let chart,
  dateAxis,
  valueAxis,
  seriesMonhtly,
  seriesTotal,
  seriesInvestment,
  seriesBand,
  valueAxisTotal,
  scrollbarX;
let cachedChartData = null;
let cachedBand = null;
// Whether each series is switched off in the legend, by its value field. Kept when the chart is
// rebuilt, also for the band while the chart has none.
const hiddenSeries = {};

function rememberHiddenSeries() {
  chart.series.each((series) => {
    // A series that has not appeared yet is also "hidden", but not by the user
    hiddenSeries[series.dataFields.valueY] =
      series.hidden ||
      (series.appeared && (series.isHidden || series.isHiding));
  });
}

// The running total is on the axis of the other series, or on its own
function applySingleAxis() {
  const singleAxis = document.getElementById('singleAxis').checked;
  seriesTotal.yAxis = singleAxis ? valueAxis : valueAxisTotal;
  // The band limits the balance, so it belongs to the running total
  if (seriesBand) {
    seriesBand.yAxis = seriesTotal.yAxis;
  }
  valueAxisTotal.disabled = singleAxis;
  valueAxis.title.text = singleAxis
    ? __('Amount')
    : // On two lines, as it is longer than the axis in some languages
      `${__('Monthly balance change')} /\n${__('Investment value')}`;
}

function initChart() {
  if (chart) {
    rememberHiddenSeries();
    chart.dispose();
  }

  applyAmChartsColorTheme(am4core, am4themes_dark);
  const colors = chartColors();

  chart = am4core.create('chartdiv', am4charts.XYChart);
  applyAmChartsLocalization(
    chart,
    window.YAFFA.userSettings.locale,
    window.YAFFA.userSettings.language,
  );

  chart.numberFormatter.intlLocales = window.YAFFA.userSettings.locale;
  chart.dateFormatter.intlLocales = window.YAFFA.userSettings.language;

  chart.numberFormatter.numberFormat = {
    ...AMCHARTS_NUMBER_FORMAT_DEFAULTS,
    style: 'currency',
    currency: window.YAFFA.userSettings.baseCurrency.iso_code,
    currencyDisplay: 'narrowSymbol',
    minimumFractionDigits: 0,
  };

  chart.dateFormatter.dateFormat = {
    year: 'numeric',
    month: 'long',
  };

  dateAxis = chart.xAxes.push(new am4charts.DateAxis());
  dateAxis.dataFields.category = 'month';
  dateAxis.dateFormatter.intlLocales = window.YAFFA.userSettings.language;
  dateAxis.dateFormats.setKey('year', { year: 'numeric' });
  dateAxis.dateFormats.setKey('month', { year: 'numeric', month: 'short' });

  // Set up event listener to date axis to highlight current month
  dateAxis.events.on('datavalidated', function (ev) {
    let axis = ev.target;
    const now = new Date();

    // Create a range
    let range = axis.axisRanges.create();
    range.date = new Date(now.getFullYear(), now.getMonth(), 1);
    range.endDate = new Date(now.getFullYear(), now.getMonth() + 1, 0);
    range.axisFill.fill = am4core.color(chartColors().highlight);
    range.axisFill.fillOpacity = 0.3;
    range.grid.strokeOpacity = 0;
  });

  valueAxis = chart.yAxes.push(new am4charts.ValueAxis());

  // The cash band of the selected account. A series and not an axis range, so the axis always
  // includes it. First, so it is drawn behind the others.
  seriesBand = null;
  if (cachedBand) {
    seriesBand = chart.series.push(new am4charts.LineSeries());
    seriesBand.dataFields.openValueY = 'band_min';
    seriesBand.dataFields.valueY = 'band_max';
    seriesBand.dataFields.dateX = 'month';
    seriesBand.strokeOpacity = 0;
    // Not `highlight`, which marks the current month
    seriesBand.fill = am4core.color(colors.recommended);
    seriesBand.fillOpacity = 0.25;
    seriesBand.name = __('Cash plan band');
    seriesBand.tooltipText = '{name}: [b]{openValueY} – {valueY}[/]';
  }

  // Monthly account balance fact bars
  seriesMonhtly = chart.series.push(new am4charts.ColumnSeries());
  seriesMonhtly.dataFields.valueY = 'account_balance';
  seriesMonhtly.yAxis = valueAxis;
  seriesMonhtly.dataFields.dateX = 'month';
  seriesMonhtly.name = __('Monthly balance change');
  seriesMonhtly.columns.template.strokeOpacity = 0;
  seriesMonhtly.tooltipText = '{dateX}: [b]{valueY}[/]';
  seriesMonhtly.fill = am4core.color(colors.income);
  seriesMonhtly.columns.template.fill = am4core.color(colors.income);
  seriesMonhtly.columns.template.adapter.add('fill', function (fill, target) {
    if (target.dataItem && target.dataItem.valueY < 0) {
      return am4core.color(colors.expense);
    }

    return fill;
  });

  // Running total line for account balance fact
  seriesTotal = chart.series.push(new am4charts.LineSeries());
  seriesTotal.dataFields.valueY = 'account_balance_running_total';
  seriesTotal.dataFields.dateX = 'month';
  seriesTotal.strokeWidth = 2;
  seriesTotal.stroke = am4core.color(colors.total);
  seriesTotal.fill = am4core.color(colors.total);
  seriesTotal.name = __('Running total');
  seriesTotal.tooltipText = '{dateX}: [b]{valueY}[/]';

  // Line for the investment value fact
  seriesInvestment = chart.series.push(new am4charts.LineSeries());
  seriesInvestment.dataFields.valueY = 'investment_value';
  seriesInvestment.dataFields.dateX = 'month';
  seriesInvestment.strokeWidth = 2;
  seriesInvestment.stroke = am4core.color(colors.investment);
  seriesInvestment.fill = am4core.color(colors.investment);
  seriesInvestment.name = __('Investment value');
  seriesInvestment.tooltipText = '{dateX}: [b]{valueY}[/]';

  valueAxisTotal = chart.yAxes.push(new am4charts.ValueAxis());
  valueAxisTotal.renderer.opposite = true;
  valueAxisTotal.title.text = __('Running total');
  valueAxis.title.textAlign = 'middle';
  applySingleAxis();

  chart.series.each((series) => {
    series.hidden = hiddenSeries[series.dataFields.valueY] ?? false;
  });

  scrollbarX = new am4charts.XYChartScrollbar();
  scrollbarX.series.push(seriesMonhtly);
  chart.scrollbarX = scrollbarX;

  chart.legend = new am4charts.Legend();
  chart.cursor = new am4charts.XYCursor();
}

// amCharts downloads while the report data is fetched; everything touching the chart waits for it
let am4core, am4charts, am4themes_dark;
const chartReady = loadAmCharts().then((amCharts) => {
  ({ am4core, am4charts, am4themes_dark } = amCharts);
  am4core.useTheme(amCharts.am4themes_animated);
  initChart();
});

// Rebuilds the chart, as the band series only exists for an account with a band
function renderChart() {
  initChart();
  chart.data = cachedBand
    ? cachedChartData.map((row) => ({
        ...row,
        band_min: cachedBand.min,
        band_max: cachedBand.max,
      }))
    : cachedChartData;
}

function reloadData() {
  const url = window.route('api.v1.reports.cashflow', {
    withForecast: document.getElementById('withForecast').checked,
    accountEntity: accountElement.value || undefined,
  });

  document.getElementById('btnReload').disabled = true;

  pollUntilReady(() => fetch(url).then((response) => response.json()), {
    onBusy: function (message) {
      document.getElementById('placeholder').classList.remove('hidden');
      document.getElementById('chartdiv').classList.add('hidden');

      toastHelpers.showWarningToast(message);
    },
    onReady: (data) => chartReady.then(() => onCashflowDataReady(data)),
    onError: function (error) {
      console.error(error);
      document.getElementById('btnReload').disabled = false;
    },
  });
}

function onCashflowDataReady(data) {
  cachedChartData = data.chartData;
  cachedBand = data.band ?? null;
  document.getElementById('placeholder').classList.add('hidden');
  document.getElementById('chartdiv').classList.remove('hidden');
  renderChart();

  // Log exchange rate details to the browser console to help diagnose currency conversion issues
  if (data.debug && data.debug.length > 0) {
    const baseCurrency = window.YAFFA.userSettings.baseCurrency.iso_code;
    const flaggedCount = data.debug.filter(
      (r) => r.flags && r.flags.length > 0,
    ).length;
    const groupLabel =
      flaggedCount > 0
        ? `Cashflow debug ⚠ ${flaggedCount} flagged row(s) (base currency: ${baseCurrency})`
        : `Cashflow debug: currency exchange rate details (base currency: ${baseCurrency})`;

    console.groupCollapsed(groupLabel);
    console.table(
      data.debug.map((row) => ({
        Month: row.month,
        Type: row.transaction_type,
        Currency: row.currency_iso_code,
        'Raw amount': row.raw_amount,
        'Exchange rate': row.is_base_currency
          ? '(base currency, rate: 1)'
          : row.exchange_rate != null
            ? row.exchange_rate
            : '⚠ no rate found, used 1:1 fallback',
        'Rate source month':
          row.rate_source_month != null
            ? row.rate_source_month
            : row.is_base_currency
              ? '(base currency)'
              : '⚠ no rate found, fallback to 1:1',
        'Converted amount': row.converted_amount,
        Flags: row.flags && row.flags.length > 0 ? row.flags.join(', ') : '',
      })),
    );

    const flaggedRows = data.debug.filter((r) => r.flags && r.flags.length > 0);
    if (flaggedRows.length > 0) {
      console.warn('Flagged rows:', flaggedRows);
    }

    console.groupEnd();
  }

  // Check for warnings about currencies without rates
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

  document.getElementById('btnReload').disabled = false;
}

const accountElement = document.getElementById('cashflowAccount');

function rebuildUrl() {
  let params = [];

  // Accounts
  if (accountElement.value) {
    params.push('accountEntity=' + accountElement.value);
  }

  // With forecast
  if (document.getElementById('withForecast').checked) {
    params.push('withForecast=1');
  }

  window.history.pushState(
    '',
    '',
    window.location.origin + window.location.pathname + '?' + params.join('&'),
  );
}

// Account filter
const accountSelect = createRemoteSelect(accountElement, {
  url: '/api/v1/accounts',
  params: (term) => ({ q: term || undefined, withInactive: true }),
  mapResult: (account) => ({ id: account.id, text: account.name }),
  placeholder: __('Select account'),
  onSelect: rebuildUrl,
  onClear: rebuildUrl,
});

// Input event listeners
document
  .getElementById('singleAxis')
  .addEventListener('change', () => chartReady.then(applySingleAxis));
document.getElementById('withForecast').addEventListener('change', rebuildUrl);
document.getElementById('btnReload').addEventListener('click', reloadData);

// Default account
if (window.presetAccount) {
  window.axios
    .get('/api/v1/accounts/' + window.presetAccount)
    .then(({ data }) => {
      setSelected(accountSelect, { id: data.id, text: data.name });

      // Initial data for the preset account
      reloadData();
    });
} else {
  // Initial data for all accounts
  reloadData();
}

/**
 * Initialize dismissible alert for rate note
 * Fetches user's preference and shows alert only if not previously dismissed
 * Saves preference when user closes the alert
 */
function initializeRateNoteAlert() {
  const dismissKey = 'dismissCashflowRateNote';
  const alert = document.getElementById('cashflowRateNoteAlert');

  if (!alert) return;

  // Check if user has dismissed this alert before
  fetch(window.route('api.v1.users.me.preferences.get', { key: dismissKey }))
    .then((response) => response.json())
    .then((data) => {
      // Only show alert if user has NOT dismissed it
      if (data.value !== true) {
        alert.classList.remove('hidden');
      }
    })
    .catch((error) =>
      console.error('Failed to fetch dismissal preference:', error),
    );

  // Handle dismiss button click
  const dismissButton = alert.querySelector('[data-bs-dismiss="alert"]');
  if (dismissButton) {
    dismissButton.addEventListener('click', () => {
      fetch(
        window.route('api.v1.users.me.preferences.set', {
          key: dismissKey,
        }),
        {
          method: 'PUT',
          headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')
              .content,
            'Content-Type': 'application/json',
          },
        },
      ).catch((error) =>
        console.error('Failed to save dismissal preference:', error),
      );
    });
  }
}

// Initialize rate note alert when DOM is ready
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initializeRateNoteAlert);
} else {
  initializeRateNoteAlert();
}

document.addEventListener(COLOR_MODE_EVENT, async () => {
  await chartReady;
  if (cachedChartData) {
    renderChart();
  } else {
    initChart();
  }
});
