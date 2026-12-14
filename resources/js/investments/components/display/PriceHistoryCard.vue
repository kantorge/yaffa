<template>
  <div class="card mb-3">
    <div class="card-header d-flex justify-content-between">
      <div class="card-title">
        {{ __('Investment price history') }}
      </div>
      <div>
        <template v-if="!hideActions">
          <a :href="priceListUrl" class="btn btn-sm btn-primary">
            <span
              class="fa fa-search"
              :title="__('List and manage investment prices')"
            ></span>
          </a>
        </template>
      </div>
    </div>
    <div class="card-body">
      <div v-if="hasData">
        <div ref="chartPrice" class="chart-container"></div>
      </div>
      <div v-else>
        <div class="text-center text-muted">
          {{ __('No data available') }}
        </div>
      </div>
    </div>
  </div>
</template>

<script>
  import { loadAmCharts } from '@/shared/lib/charts/loadAmCharts';
  import { __ } from '@/shared/lib/i18n';
  import {
    applyAmChartsLocalization,
    AMCHARTS_NUMBER_FORMAT_DEFAULTS,
  } from '@/shared/lib/i18n/amcharts';
  import {
    applyAmChartsColorTheme,
    COLOR_MODE_EVENT,
  } from '@/shared/lib/ui/amchartsColorTheme';

  // Set by mounted() once amCharts is loaded
  let am4core = null;
  let am4charts = null;
  let am4themes_animated = null;
  let am4themes_dark = null;

  export default {
    name: 'PriceHistoryCard',
    props: {
      prices: { type: Array, required: true },
      investment: { type: Object, required: true },
      locale: {
        type: String,
        default: () =>
          window.YAFFA ? window.YAFFA.userSettings.locale : navigator.language,
      },
      hideActions: {
        type: Boolean,
        default: false,
      },
    },
    computed: {
      hasData() {
        return this.prices && this.prices.length > 0;
      },
      priceListUrl() {
        return this.route
          ? this.route('investment-price.list', {
              investment: this.investment.id,
            })
          : '#';
      },
    },
    watch: {
      prices() {
        if (this.chart && this.hasData) {
          this.chart.data = this.prices;
          return;
        }
        if (this.chart) {
          // No data: the chart container is removed from the DOM
          this.chart.dispose();
          this.chart = null;
        }
        if (!this.chart && this.hasData) {
          // Chart container only exists once there is data
          this.$nextTick(() => this.createChart());
        }
      },
    },
    async mounted() {
      const amCharts = await loadAmCharts();
      if (!am4core) {
        ({ am4core, am4charts, am4themes_animated, am4themes_dark } = amCharts);
      }
      // Unmounted while amCharts was loading
      if (this.$.isUnmounted) {
        return;
      }

      // Registered even without data: the prices watcher creates the chart when data arrives
      this._colorModeHandler = () => {
        if (!this.hasData) return;
        if (this.chart) this.chart.dispose();
        this.createChart();
      };
      document.addEventListener(COLOR_MODE_EVENT, this._colorModeHandler);

      if (!this.hasData) return;

      this.createChart();
    },
    beforeUnmount() {
      document.removeEventListener(COLOR_MODE_EVENT, this._colorModeHandler);
      if (this.chart) {
        this.chart.dispose();
      }
    },
    methods: {
      __,
      createChart() {
        // Called again by mounted() once amCharts is loaded
        if (!am4core) {
          return;
        }

        am4core.useTheme(am4themes_animated);
        applyAmChartsColorTheme(am4core, am4themes_dark);

        let chart = am4core.create(this.$refs.chartPrice, am4charts.XYChart);
        applyAmChartsLocalization(
          chart,
          this.locale,
          window.YAFFA.userSettings.language,
        );
        chart.data = this.prices;
        chart.dateFormatter.inputDateFormat = 'yyyy-MM-dd';
        chart.numberFormatter.intlLocales = this.locale;
        chart.numberFormatter.numberFormat = {
          ...AMCHARTS_NUMBER_FORMAT_DEFAULTS,
          style: 'currency',
          currency: this.investment.currency.iso_code,
          currencyDisplay: 'narrowSymbol',
          minimumFractionDigits: 0,
        };

        let categoryAxis = chart.xAxes.push(new am4charts.DateAxis());
        categoryAxis.dataFields = { category: 'date' };

        chart.yAxes.push(new am4charts.ValueAxis());
        let series = chart.series.push(new am4charts.LineSeries());
        series.dataFields.valueY = 'price';
        series.dataFields.dateX = 'date';
        series.strokeWidth = 3;
        series.minBulletDistance = 15;

        let bullet = series.bullets.push(new am4charts.Bullet());
        let square = bullet.createChild(am4core.Rectangle);
        square.width = 5;
        square.height = 5;
        square.horizontalCenter = 'middle';
        square.verticalCenter = 'middle';

        let scrollbarX = new am4charts.XYChartScrollbar();
        scrollbarX.series.push(series);
        chart.scrollbarX = scrollbarX;

        this.chart = chart;
      },
    },
  };
</script>
