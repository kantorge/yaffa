// The pure part of the logic shared by the transaction forms (see transactionFormMixin.js). Relative imports
// only, so that Node can load it in the tests.
import {
  RRule,
  byDayToRRuleWeekday,
  parseIsoDate,
  toDateInputValue,
  toIsoDateString,
  toRRuleDate,
} from '../../shared/lib/date/isoDate.js';

/**
 * Amounts may arrive as fixed-scale decimal strings (e.g. "12.5000" from MoneyCast or an AI draft): Number()
 * drops the trailing zeros, the same way MathInput normalizes what the user types.
 */
export function toFormAmount(value) {
  return value === null || value === undefined || value === ''
    ? value
    : Number(value);
}

/** The day before a date, as 'YYYY-MM-DD'; null if there is no valid date. */
export function dayBefore(value) {
  const date = parseIsoDate(value);
  if (!date) {
    return null;
  }

  // A copy: parseIsoDate() returns a Date as it is
  const previous = new Date(date);
  previous.setDate(previous.getDate() - 1);
  return toIsoDateString(previous);
}

/**
 * The form's schedule_config of a transaction's schedule.
 *
 * Dates are kept as plain 'YYYY-MM-DD' strings, never Date objects: JSON.stringify() on submit serializes a
 * Date in UTC, which can shift the calendar day back by one for anyone east of UTC.
 */
export function toScheduleConfig(schedule) {
  return {
    frequency: schedule.frequency,
    count: schedule.count,
    interval: schedule.interval,
    by_day: schedule.by_day,
    by_month: schedule.by_month,
    start_date: toDateInputValue(schedule.start_date) || null,
    next_date: toDateInputValue(schedule.next_date) || null,
    automatic_recording: schedule.automatic_recording,
    end_date: toDateInputValue(schedule.end_date) || null,
    inflation: schedule.inflation,
  };
}

/**
 * Replacing a schedule: the original one ends yesterday, and the new one starts today.
 *
 * @returns {{original: Object, changes: Object}} The closed original schedule, and what changes in the new one
 */
export function replaceSchedule(config, isSchedule, today = new Date()) {
  const start = toIsoDateString(today);
  const end = toDateInputValue(config.end_date);

  return {
    original: {
      frequency: config.frequency,
      count: config.count,
      interval: config.interval,
      by_day: config.by_day,
      by_month: config.by_month,
      inflation: config.inflation,
      start_date: config.start_date,
      automatic_recording: config.automatic_recording,
      // No next date: the original schedule has ended
      next_date: null,
      end_date: dayBefore(today),
    },
    changes: {
      start_date: start,
      ...(isSchedule ? { next_date: start } : {}),
      // The new schedule can't be over before its first occurrence
      ...(end && end < start ? { end_date: null } : {}),
    },
  };
}

/**
 * Predicts whether catching up to today would close this schedule, by checking whether the rule (anchored at
 * start_date, same as the backend's TransactionSchedule::catchUpToDate()) has any occurrence left on or after
 * today. next_date doesn't need to be considered separately: it's always one of the rule's own occurrences, so
 * "no occurrence on/after today anywhere in the rule" and "no occurrence on/after today reachable from
 * next_date" agree.
 */
export function catchUpClosesSchedule(schedule, today = new Date()) {
  if (!schedule?.frequency || !schedule?.start_date) {
    return false;
  }

  const start = toRRuleDate(schedule.start_date);
  if (!start) {
    return false;
  }

  try {
    const rule = new RRule({
      freq: RRule[schedule.frequency],
      interval: schedule.interval || 1,
      dtstart: start,
      until: schedule.end_date ? toRRuleDate(schedule.end_date) : null,
      count: schedule.count || null,
      byweekday: schedule.by_day ? byDayToRRuleWeekday(schedule.by_day) : null,
      bymonth: schedule.by_month || null,
    });

    return rule.after(toRRuleDate(today), true) === null;
  } catch {
    return false;
  }
}
