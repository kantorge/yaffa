/**
 * amCharts is by far the largest dependency, so chart components and report pages load it only when
 * they are about to draw a chart, instead of importing it statically. Loaded once per page.
 *
 * @returns {Promise<{am4core: object, am4charts: object, am4themes_animated: object, am4themes_dark: object, am4themes_kelly: object}>}
 */
let loading = null;

export function loadAmCharts() {
  if (loading) {
    return loading;
  }

  loading = Promise.all([
    import('@amcharts/amcharts4/core'),
    import('@amcharts/amcharts4/charts'),
    import('@amcharts/amcharts4/themes/animated'),
    import('@amcharts/amcharts4/themes/dark'),
    import('@amcharts/amcharts4/themes/kelly'),
  ])
    .then(([am4core, am4charts, animated, dark, kelly]) => ({
      am4core,
      am4charts,
      am4themes_animated: animated.default,
      am4themes_dark: dark.default,
      am4themes_kelly: kelly.default,
    }))
    .catch((error) => {
      // A failed chunk download is not cached: the next caller tries again
      loading = null;
      throw error;
    });

  return loading;
}
