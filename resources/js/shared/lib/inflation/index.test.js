import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spreadBudget } from '../../../reports/budgetSpread.js';
import {
  adjustCategoryData,
  adjustMonthMap,
  adjustRows,
  adjustTransactions,
  inflationFactor,
  loadInflationAdjusted,
  overviewTotals,
  saveInflationAdjusted,
  uncoveredYears,
} from './index.js';

// Rates: 10% for 2023, 20% for 2024
const adjustment = Object.freeze({
  reference_year: 2025,
  factors: Object.freeze({ 2023: 1.32, 2024: 1.2, 2025: 1 }),
  missing_years: Object.freeze([]),
});
const near = (actual, expected) =>
  assert.ok(Math.abs(actual - expected) < 1e-9, `${actual} != ${expected}`);

test('factor inside and outside the recorded range', () => {
  assert.equal(inflationFactor(2024, adjustment), 1.2);
  assert.equal(inflationFactor(2025, adjustment), 1);
  assert.equal(inflationFactor(2030, adjustment), 1);
  assert.equal(inflationFactor(2010, adjustment), 1.32);
  assert.equal(inflationFactor(2010, null), 1);
});

test('uncovered years depend on the earliest year of the data', () => {
  const gaps = {
    reference_year: 2025,
    factors: { 2018: 1.5, 2019: 1.4, 2025: 1 },
    missing_years: [2020, 2021],
  };
  // Rates of 2018, 2019 and 2022-2024: a rate converts the amounts of its own year
  assert.deepEqual(uncoveredYears(2016, gaps), [2016, 2017, 2020, 2021]);
  assert.deepEqual(uncoveredYears(2018, gaps), [2020, 2021]);
  assert.deepEqual(uncoveredYears(2021, gaps), [2021]);
  assert.deepEqual(uncoveredYears(2024, gaps), []);
  assert.deepEqual(uncoveredYears(null, gaps), [2020, 2021]);
  assert.deepEqual(uncoveredYears(2000, null), []);
});

test('transactions are adjusted once, without changing the input', () => {
  const input = [
    {
      date: new Date(2023, 11, 31),
      cashflow_value: -50,
      currencyRateToBase: 2,
      transaction_items: [{ amount: 50, amount_in_base: 100 }],
    },
    {
      date: new Date(2025, 0, 1),
      cashflow_value: -100,
      currencyRateToBase: 1,
      transaction_items: [],
    },
  ];
  const snapshot = structuredClone(input);
  const [old, recent] = adjustTransactions(input, adjustment);

  // Both ways of calculating a base-currency amount give the same result
  near(old.cashflow_value * old.currencyRateToBase, -132);
  near(old.transaction_items[0].amount_in_base, 132);
  // Amounts in the transaction currency are kept
  assert.equal(old.cashflow_value, -50);
  assert.equal(old.transaction_items[0].amount, 50);
  assert.equal(recent, input[1]);

  assert.deepEqual(input, snapshot);
  assert.equal(adjustTransactions(input, null), input);
});

test('missing transaction values stay missing', () => {
  const [result] = adjustTransactions(
    [{ date: new Date(2023, 0, 1), transaction_items: undefined }],
    adjustment,
  );
  assert.equal(result.currencyRateToBase, undefined);
  assert.equal(result.transaction_items, undefined);
});

test('category values are adjusted by month, totals are kept', () => {
  const input = {
    Food: {
      values: { '2023-12': 100, '2024-01': 100, '2025-01': -100 },
      depositTotal: 100,
      withdrawalTotal: 200,
    },
  };
  const snapshot = structuredClone(input);
  const { Food } = adjustCategoryData(input, adjustment);

  near(Food.values['2023-12'], 132);
  near(Food.values['2024-01'], 120);
  assert.equal(Food.values['2025-01'], -100);
  assert.equal(Food.withdrawalTotal, 200);
  assert.deepEqual(input, snapshot);
});

test('chart rows keep null values and the original rows', () => {
  const input = [
    { period: '2024-01-01', actual: null, budget: 0, forecast: -10 },
  ];
  const [row] = adjustRows(input, ['actual', 'budget', 'forecast'], adjustment);

  assert.equal(row.actual, null);
  assert.equal(row.budget, 0);
  near(row.forecast, -12);
  assert.equal(input[0].forecast, -10);
});

test('each month of a budget spread over two years uses its own year', () => {
  const { rows } = spreadBudget(
    [
      {
        period: '2024-07-01',
        actual: null,
        budget: -1200,
        forecast: 0,
        budgetBreakdown: [
          {
            amount: -1200,
            transaction_schedule: { frequency: 'YEARLY', interval: 1 },
          },
        ],
      },
    ],
    1,
  );
  const adjusted = adjustRows(rows, ['budget'], adjustment);

  near(adjusted.find((r) => r.period === '2024-12-01').budget, -120);
  near(adjusted.find((r) => r.period === '2025-01-01').budget, -100);
});

test('values keyed by month are adjusted', () => {
  const input = new Map([
    ['2024-12', -100],
    ['2025-01', -100],
  ]);
  const result = adjustMonthMap(input, adjustment);

  near(result.get('2024-12'), -120);
  assert.equal(result.get('2025-01'), -100);
  assert.equal(input.get('2024-12'), -100);
});

test('overview shows adjusted totals only if enabled and available', () => {
  const overview = {
    withdrawal_total: '300.0000',
    deposit_total: '0.0000',
    withdrawal_total_adjusted: '352.0000',
    deposit_total_adjusted: '0.0000',
  };

  assert.deepEqual(overviewTotals(overview, true), {
    paid: '352.0000',
    received: '0.0000',
    adjusted: true,
  });
  assert.equal(overviewTotals(overview, false).paid, '300.0000');
  assert.deepEqual(
    overviewTotals({ ...overview, withdrawal_total_adjusted: null }, true),
    { paid: '300.0000', received: '0.0000', adjusted: false },
  );
});

test('the choice is remembered, and ignored without rates', () => {
  const data = {};
  const storage = {
    getItem: (key) => data[key] ?? null,
    setItem: (key, value) => (data[key] = value),
  };

  assert.equal(loadInflationAdjusted(adjustment, storage), false);
  saveInflationAdjusted(true, storage);
  assert.equal(loadInflationAdjusted(adjustment, storage), true);
  assert.equal(loadInflationAdjusted(null, storage), false);
  saveInflationAdjusted(false, storage);
  assert.equal(loadInflationAdjusted(adjustment, storage), false);
});

test('unavailable storage means off, without an error', () => {
  const broken = {
    getItem: () => {
      throw new Error('blocked');
    },
    setItem: () => {
      throw new Error('blocked');
    },
  };

  assert.equal(loadInflationAdjusted(adjustment, broken), false);
  assert.doesNotThrow(() => saveInflationAdjusted(true, broken));
});
