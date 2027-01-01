// Free of '@/' imports and browser globals, so that Node can load it in the JS tests. The rest of the app
// imports these functions from '@/shared/lib/helpers'.
import * as rrule from 'rrule';

// Vite loads rrule's ES module, Node its CommonJS build, which has only a default export. (Copied, because the
// bundler warns about reading the missing default export from the ES module.)
const library = { ...rrule };
export const RRule = library.RRule ?? library.default.RRule;

/**
 * Parse an ISO date-only string ("YYYY-MM-DD") as a local calendar date.
 *
 * new Date("YYYY-MM-DD") is specified to treat the string as UTC midnight,
 * which shifts the displayed date backward by one day for users in timezones
 * west of UTC. This function constructs the Date from components so it always
 * lands in the browser's local timezone.
 *
 * @param {string|null} dateString
 * @returns {Date|null}
 */
export function parseIsoDate(dateString) {
  if (!dateString) return null;
  if (dateString instanceof Date) return dateString;
  const match = String(dateString).match(/^(\d{4})-(\d{2})-(\d{2})/);
  if (!match) return null;
  const y = Number(match[1]);
  const m = Number(match[2]);
  const d = Number(match[3]);
  if (m < 1 || m > 12) return null;
  return new Date(y, m - 1, d);
}

// Return the ISO "YYYY-MM-DD" representation of a Date in local time.
export function toIsoDateString(date) {
  if (!(date instanceof Date)) {
    date = new Date();
  }
  const y = date.getFullYear();
  const m = String(date.getMonth() + 1).padStart(2, '0');
  const d = String(date.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}

// Normalizes a Date object, an ISO 'YYYY-MM-DD' string, a full ISO datetime
// string (e.g. a Carbon 'datetime'-cast attribute like "2026-06-26T00:00:00.000000Z"),
// or a null/undefined value into the plain 'YYYY-MM-DD' string native
// `<input type="date">` elements require for their value/v-model binding -
// anything else silently renders blank per the HTML date-input spec.
export function toDateInputValue(value) {
  if (!value) return '';
  if (value instanceof Date) return toIsoDateString(value);
  const match = String(value).match(/^(\d{4}-\d{2}-\d{2})/);
  return match ? match[1] : '';
}

// RRule reads a Date's UTC getters, not its local ones, so a local-midnight
// Date (e.g. from parseIsoDate) has to be re-expressed with matching UTC
// fields before use - otherwise occurrences can land a day off for anyone
// outside UTC. Accepts either a Date or a 'YYYY-MM-DD' string.
export function toRRuleDate(value) {
  if (!value) {
    return null;
  }

  if (value instanceof Date) {
    return new Date(
      Date.UTC(value.getFullYear(), value.getMonth(), value.getDate()),
    );
  }

  const parts = String(value).split('-').map(Number);
  if (parts.length !== 3) {
    return null;
  }

  const [year, month, day] = parts;
  return new Date(Date.UTC(year, month - 1, day));
}

/**
 * Converts a stored RFC5545 ordinal BYDAY token (e.g. "1WE", "-1FR") into
 * the rrule.js Weekday instance used for RRule's byweekday option.
 *
 * @param {string} token
 * @returns {object}
 */
export function byDayToRRuleWeekday(token) {
  const weekdayCode = token.slice(-2);
  const ordinal = parseInt(token.slice(0, -2), 10);

  return RRule[weekdayCode].nth(ordinal);
}
