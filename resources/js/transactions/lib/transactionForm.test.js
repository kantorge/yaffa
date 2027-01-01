import assert from 'node:assert/strict';
import test from 'node:test';
import {
  catchUpClosesSchedule,
  dayBefore,
  replaceSchedule,
  toFormAmount,
  toScheduleConfig,
} from './transactionForm.js';

const today = new Date(2026, 2, 1, 23, 30);
const schedule = {
  frequency: 'MONTHLY',
  count: null,
  interval: 2,
  by_day: '-1FR',
  by_month: 3,
  start_date: '2025-01-31',
  next_date: '2026-03-31',
  automatic_recording: true,
  end_date: '2027-01-31',
  inflation: 1.5,
};

test('amounts lose their trailing zeros, and empty values stay as they are', () => {
  assert.equal(toFormAmount('12.5000'), 12.5);
  assert.equal(toFormAmount('0.0000'), 0);
  assert.equal(toFormAmount(null), null);
  assert.equal(toFormAmount(undefined), undefined);
  assert.equal(toFormAmount(''), '');
});

test('the day before crosses months and leaves its argument alone', () => {
  assert.equal(dayBefore('2026-03-01'), '2026-02-28');
  const date = new Date(2026, 0, 1);
  assert.equal(dayBefore(date), '2025-12-31');
  assert.equal(date.getFullYear(), 2026);
  assert.equal(dayBefore(null), null);
  assert.equal(dayBefore('nonsense'), null);
});

test('a schedule is copied with plain date strings', () => {
  const config = toScheduleConfig({
    ...schedule,
    id: 5,
    start_date: '2025-01-31T00:00:00.000000Z',
    next_date: new Date(2026, 2, 31),
    end_date: null,
  });
  assert.deepEqual(config, { ...schedule, end_date: null });
});

test('replacing a schedule ends the original yesterday and starts the new one today', () => {
  const { original, changes } = replaceSchedule(schedule, true, today);
  assert.deepEqual(original, {
    ...schedule,
    next_date: null,
    end_date: '2026-02-28',
  });
  assert.deepEqual(changes, {
    start_date: '2026-03-01',
    next_date: '2026-03-01',
  });
});

test('replacing clears an end date in the past, and sets a next date only for a schedule', () => {
  const replace = (end_date) =>
    replaceSchedule({ ...schedule, end_date }, false, today).changes;

  assert.deepEqual(replace('2026-02-28'), {
    start_date: '2026-03-01',
    end_date: null,
  });
  assert.deepEqual(replace('2026-03-01'), { start_date: '2026-03-01' });
});

test('catching up closes a schedule without occurrences from today on', () => {
  const closes = (changes) =>
    catchUpClosesSchedule(
      { frequency: 'DAILY', interval: 1, start_date: '2026-02-01', ...changes },
      today,
    );

  assert.equal(closes({}), false);
  assert.equal(closes({ end_date: '2026-02-28' }), true);
  assert.equal(closes({ end_date: '2026-03-01' }), false);
  assert.equal(closes({ count: 28 }), true);
  assert.equal(closes({ count: 29 }), false);
  assert.equal(
    closes({ frequency: 'MONTHLY', by_day: '-1FR', end_date: '2026-03-26' }),
    true,
  );
  assert.equal(
    closes({ frequency: 'MONTHLY', by_day: '-1FR', end_date: '2026-03-27' }),
    false,
  );
});

test('an incomplete or invalid schedule is never reported as closing', () => {
  assert.equal(catchUpClosesSchedule(undefined, today), false);
  assert.equal(catchUpClosesSchedule({ frequency: 'DAILY' }, today), false);
  assert.equal(
    catchUpClosesSchedule(
      { frequency: 'MONTHLY', start_date: '2020-01-01', by_day: 'XX' },
      today,
    ),
    false,
  );
});
