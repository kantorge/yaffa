export const COLOR_MODE_EVENT = 'yaffa:colorModeChange';

/**
 * @param {object} am4core
 * @param {object} am4themes_dark from loadAmCharts(), so this module stays free of amCharts imports
 */
export function applyAmChartsColorTheme(am4core, am4themes_dark) {
  const mode =
    document.documentElement.getAttribute('data-coreui-theme') || 'light';
  if (mode === 'dark') {
    am4core.useTheme(am4themes_dark);
  } else {
    am4core.unuseTheme(am4themes_dark);
  }
}
