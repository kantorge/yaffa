export const COLOR_MODE_EVENT = 'yaffa:colorModeChange';

/**
 * Chart colours, matching the palette in resources/sass/_variables-modern.scss.
 * Green and red are only used for income and expense, so `categories` has neither. They differ from
 * the text colours of the theme: far enough apart in lightness to tell them apart with colour
 * blindness, and not too bright for large areas in dark mode. The order of
 * `categories` matters: neighbours stay distinguishable with colour blindness.
 */
const MODERN_COLORS = {
  light: {
    income: '#4a9d4e',
    expense: '#a93232',
    total: '#2f3542',
    investment: '#2f6cab',
    timeline: '#2f6cab',
    actual: '#f7931e',
    actualTrend: '#9c5a2b',
    planned: '#2f6cab',
    plannedFill: '#b5cde6',
    recommended: '#7b5ea7',
    highlight: '#9aa1af',
    empty: '#e1e4ea',
    surface: '#ffffff',
    text: '#262b36',
    categories: [
      '#f7931e',
      '#2f6cab',
      '#c2a01c',
      '#a8527f',
      '#4a94d6',
      '#9c5a2b',
      '#0f948a',
      '#7b5ea7',
    ],
  },
  dark: {
    income: '#66b36a',
    expense: '#c44e48',
    total: '#d9dee7',
    investment: '#4f8fdc',
    timeline: '#4f8fdc',
    actual: '#e07f10',
    actualTrend: '#ffc98a',
    planned: '#5fa3dc',
    plannedFill: '#35506f',
    recommended: '#b39ddb',
    highlight: '#9aa1af',
    empty: '#3d434f',
    surface: '#21252d',
    text: '#d9dee7',
    categories: [
      '#e07f10',
      '#4f8fdc',
      '#b3921c',
      '#c4639a',
      '#5fa3dc',
      '#a8642f',
      '#23a094',
      '#8a6cc4',
    ],
  },
};

// The original colours of the charts. The categories are the "kelly" theme of amCharts.
const CLASSIC_LIGHT = {
  income: '#008000',
  expense: '#ff0000',
  total: '#000000',
  investment: '#0000ff',
  timeline: '#f3c300',
  actual: '#2e86c1',
  actualTrend: '#1b4f72',
  planned: '#7e57c2',
  plannedFill: '#b39ddb',
  recommended: '#e67e22',
  highlight: '#396478',
  empty: '#dadada',
  surface: '#ffffff',
  text: '#000000',
  categories: [
    '#f3c300',
    '#875692',
    '#f38400',
    '#a1caf1',
    '#be0032',
    '#c2b280',
    '#848482',
    '#008856',
    '#e68fac',
    '#0067a5',
    '#f99379',
    '#604e97',
    '#f6a600',
    '#b3446c',
    '#dcd300',
    '#882d17',
    '#8db600',
    '#654522',
    '#e25822',
    '#2b3d26',
  ],
};

const CHART_COLORS = {
  modern: MODERN_COLORS,
  classic: {
    light: CLASSIC_LIGHT,
    // Black and pure blue lines are invisible on the dark cards
    dark: {
      ...CLASSIC_LIGHT,
      total: '#e5e9ee',
      investment: '#6ea8fe',
      surface: '#2a303d',
      text: '#ffffff',
    },
  },
};

const isDark = () =>
  document.documentElement.getAttribute('data-coreui-theme') === 'dark';

/**
 * @returns {typeof MODERN_COLORS.light} hex colours of the current theme and colour mode
 */
export function chartColors() {
  const look =
    CHART_COLORS[document.documentElement.dataset.themeLook] ??
    CHART_COLORS.modern;
  return isDark() ? look.dark : look.light;
}

let color;

function yaffaTheme(object) {
  const colors = chartColors();

  if (object.className === 'ColorSet') {
    const base = colors.categories.map((hex) => color(hex));
    // Darker shades of the same colours once they run out
    object.list = [...base, ...base.map((item) => item.lighten(-0.35))];
    object.reuse = true;
  }

  if (object.className === 'InterfaceColorSet') {
    object.setFor('background', color(colors.surface));
    object.setFor('text', color(colors.text));
    ['', 'Hover', 'Down', 'Active', 'Stroke'].forEach((state) =>
      object.setFor(`primaryButton${state}`, color(colors.total)),
    );
    object.setFor('primaryButtonText', color(colors.surface));
  }
}

/**
 * @param {object} am4core
 * @param {object} am4themes_dark from loadAmCharts(), so this module stays free of amCharts imports
 */
export function applyAmChartsColorTheme(am4core, am4themes_dark) {
  color = am4core.color;

  if (isDark()) {
    am4core.useTheme(am4themes_dark);
  } else {
    am4core.unuseTheme(am4themes_dark);
  }

  // Applied last, to override the colours of the dark theme
  am4core.unuseTheme(yaffaTheme);
  am4core.useTheme(yaffaTheme);
}
