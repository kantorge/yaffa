import en_US from '@amcharts/amcharts4/lang/en_US';
import es_ES from '@amcharts/amcharts4/lang/es_ES';
import fr_FR from '@amcharts/amcharts4/lang/fr_FR';
import hu_HU from '@amcharts/amcharts4/lang/hu_HU';
import pl_PL from '@amcharts/amcharts4/lang/pl_PL';

const amChartsLocales = {
  en_US,
  es_ES,
  fr_FR,
  hu_HU,
  pl_PL,
};

const amChartsLanguageFallbackLocales = {
  en: 'en_US',
  es: 'es_ES',
  fr: 'fr_FR',
  hu: 'hu_HU',
  pl: 'pl_PL',
};

export function normalizeAmChartsLocale(locale) {
  if (!locale || typeof locale !== 'string') {
    return null;
  }

  return locale.replace('-', '_');
}

export function resolveAmChartsLocaleCandidates(locale, language) {
  const normalizedLocale = normalizeAmChartsLocale(locale);
  const normalizedLanguage =
    typeof language === 'string' ? language.toLowerCase() : null;

  return [
    normalizedLocale,
    amChartsLanguageFallbackLocales[normalizedLanguage],
    amChartsLanguageFallbackLocales.en,
  ].filter(
    (candidate, index, list) => candidate && list.indexOf(candidate) === index,
  );
}

export async function loadAmChartsLocale(locale, language) {
  const candidates = resolveAmChartsLocaleCandidates(locale, language);

  for (const candidate of candidates) {
    const localeObject = amChartsLocales[candidate];
    if (!localeObject) {
      continue;
    }

    return localeObject;
  }

  return null;
}

import { NUMBER_FORMAT_DEFAULTS } from './format';

// Spread into chart.numberFormatter.numberFormat (amCharts hands it to Intl.NumberFormat)
export const AMCHARTS_NUMBER_FORMAT_DEFAULTS = NUMBER_FORMAT_DEFAULTS;

export async function applyAmChartsLocalization(
  chart,
  locale = window.YAFFA?.locale,
  language = window.YAFFA?.language,
) {
  if (!chart) {
    return null;
  }

  if (chart.numberFormatter && locale) {
    chart.numberFormatter.intlLocales = locale;
  }
  if (chart.dateFormatter && locale) {
    chart.dateFormatter.intlLocales = locale;
  }

  const localeObject = await loadAmChartsLocale(locale, language);
  if (localeObject && chart.language) {
    chart.language.locale = localeObject;
  }

  return localeObject;
}
