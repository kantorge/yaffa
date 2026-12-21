import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  formatShare,
  toAccountItems,
  toHoldings,
  toPie,
  toSlices,
} from './portfolio.js';

const row = (id, quantity, value, holdings = []) => ({
  id,
  name: `Investment ${id}`,
  price: value === null ? null : '1',
  quantity,
  value_base: value,
  investment_group: { id: id % 2, name: `Group ${id % 2}` },
  holdings,
});

test('toHoldings keeps held investments, the most valuable first and unknown values last', () => {
  const holdings = toHoldings([
    row(1, '2.0000', null),
    row(2, '0.0000', '0.0000'),
    row(3, '1.0000', '10.5000', [
      { account_id: 7, account_name: 'Broker', quantity: '1.0000' },
    ]),
    row(4, '-1.0000', '-3.0000'),
    row(5, '1.0000', '20.0000'),
  ]);

  assert.deepEqual(
    holdings.map(({ id, value }) => [id, value]),
    [
      [5, 20],
      [3, 10.5],
      [4, -3],
      [1, null],
    ],
  );
  assert.deepEqual(holdings[1].accounts, [
    { id: 7, name: 'Broker', quantity: 1 },
  ]);
  assert.deepEqual(holdings[1].group, { id: 1, name: 'Group 1' });
});

test('formatShare does not round a share down to zero', () => {
  assert.equal(formatShare(0.0004, 'en'), '<0.1%');
  assert.equal(formatShare(0.0005, 'en'), '0.1%');
  assert.equal(formatShare(0.25, 'en'), '25%');
  assert.equal(formatShare(1, 'en'), '100%');
});

test('toSlices sums the values that count, and tells if any did not', () => {
  const items = [
    { key: 'a', name: 'A', value: 5 },
    { key: 'b', name: 'B', value: 30 },
    { key: 'a', name: 'A', value: 10 },
    { key: 'a', name: 'A', value: -4 },
    { key: 'c', name: 'C', value: null },
    { key: 'd', name: 'D', value: 0 },
  ];

  assert.deepEqual(toSlices(items), {
    slices: [
      { name: 'B', value: 30 },
      { name: 'A', value: 15 },
    ],
    total: 45,
    incomplete: true,
  });
  assert.equal(toSlices(items.slice(0, 3)).incomplete, false);
  assert.equal(toSlices(items.slice(-1)).incomplete, false);
  assert.deepEqual(toSlices([]), { slices: [], total: 0, incomplete: false });
});

test('toAccountItems splits the value of an investment over the accounts that hold it', () => {
  const account = (id, quantity) => ({ id, name: `Account ${id}`, quantity });
  const { items, split } = toAccountItems([
    { value: 90, accounts: [account(1, 2), account(2, 1)] },
    // More was sold from account 2 than it held: 4 - 1 = 3 held, all of it shown on account 1
    { value: 30, accounts: [account(1, 4), account(2, -1)] },
    { value: null, accounts: [account(3, 5)] },
  ]);

  assert.equal(split, true);
  assert.deepEqual(toSlices(items), {
    slices: [
      { name: 'Account 1', value: 90 },
      { name: 'Account 2', value: 30 },
    ],
    total: 120,
    incomplete: true,
  });
  assert.equal(
    toAccountItems([{ value: 5, accounts: [account(1, 1)] }]).split,
    false,
  );
});

test('toPie gives every chart the total of the investments', () => {
  // Split in three, 33.338333… adds up to 100.01499999999999, which shows as 100.01
  const accounts = [1, 2, 3].map((id) => ({ id, name: `A${id}`, quantity: 1 }));
  const investments = [
    { id: 1, name: 'I', group: { id: 1, name: 'G' }, value: 100.015, accounts },
  ];

  ['investment', 'group', 'account'].forEach((by) =>
    assert.equal(toPie(investments, by).total, 100.015),
  );
});
