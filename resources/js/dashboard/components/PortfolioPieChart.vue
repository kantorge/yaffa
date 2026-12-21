<template>
  <div>
    <div ref="chart" class="portfolio-pie-chart" aria-hidden="true"></div>
    <!-- The chart shows the details only on hover -->
    <ul class="visually-hidden" :aria-label="label">
      <li v-for="(slice, index) in data" :key="index">
        {{ slice.name }}: {{ slice.valueText }} ({{ slice.shareText }})
      </li>
    </ul>
  </div>
</template>

<script>
  import { loadAmCharts } from '@/shared/lib/charts/loadAmCharts';
  import { toFormattedCurrency } from '@/shared/lib/i18n';
  import {
    applyAmChartsColorTheme,
    COLOR_MODE_EVENT,
  } from '@/shared/lib/ui/amchartsColorTheme';
  import { formatShare } from '../portfolio';

  /**
   * Pie chart of the portfolio widgets, without labels or legend: the tooltip of a slice tells its name, value and
   * share. The slices do not change once it is drawn: the widget renders it only when its data is ready.
   */
  export default {
    name: 'PortfolioPieChart',

    props: {
      // {name, value}: values above zero, in the base currency
      slices: {
        type: Array,
        required: true,
      },
      // Name of the chart, for assistive technology, which gets the slices as a list
      label: {
        type: String,
        required: true,
      },
    },

    computed: {
      // Slices with their texts, for the tooltips and the list
      data() {
        const locale = window.YAFFA.userSettings.locale;
        const total = this.slices.reduce((sum, { value }) => sum + value, 0);

        return this.slices.map(({ name, value }) => ({
          name,
          value,
          valueText: toFormattedCurrency(
            value,
            locale,
            window.YAFFA.userSettings.baseCurrency,
          ),
          shareText: formatShare(value / total, locale),
        }));
      },
    },

    async mounted() {
      this.amCharts = await loadAmCharts();
      // Unmounted while amCharts was loading
      if (this.$.isUnmounted) {
        return;
      }

      this.draw();
      this.onColorModeChange = () => this.draw();
      document.addEventListener(COLOR_MODE_EVENT, this.onColorModeChange);
    },

    beforeUnmount() {
      document.removeEventListener(COLOR_MODE_EVENT, this.onColorModeChange);
      this.chart?.dispose();
    },

    methods: {
      draw() {
        const { am4core, am4charts, am4themes_animated, am4themes_dark } =
          this.amCharts;
        this.chart?.dispose();
        am4core.useTheme(am4themes_animated);
        applyAmChartsColorTheme(am4core, am4themes_dark);

        const chart = am4core.create(this.$refs.chart, am4charts.PieChart);
        // Copies, as amCharts adds to the data
        chart.data = this.data.map((slice) => ({ ...slice }));

        const series = chart.series.push(new am4charts.PieSeries());
        series.dataFields.value = 'value';
        series.dataFields.category = 'name';
        series.labels.template.disabled = true;
        series.ticks.template.disabled = true;
        series.slices.template.tooltipText =
          '{category}: {valueText} ({shareText})';

        this.chart = chart;
      },
    },
  };
</script>

<style scoped>
  .portfolio-pie-chart {
    height: 240px;
  }
</style>
