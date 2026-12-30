import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  applyKey,
  isSameArrangement,
  isSameLayout,
  keepUnknown,
  moveInList,
  newWidgetTypes,
  normalizeLayout,
  serializeNodes,
} from './layout.js';

const widgets = {
  onboarding: { minW: 4 },
  balance: { minW: 4 },
  calendar: { minW: 5, announce: true },
};
const item = (type, x, w) => ({ type, x, w });
const types = (layout) => layout.map(({ type }) => type);

test('normalizeLayout drops unknown types, duplicates and extra keys', () => {
  assert.deepEqual(
    normalizeLayout(
      [
        { ...item('balance', 0, 5), extra: 1 },
        item('gone', 0, 4),
        item('toString', 0, 4),
        item('balance', 5, 5),
      ],
      widgets,
    ),
    [item('balance', 0, 5)],
  );
});

test('normalizeLayout drops the onboarding card only if it was dismissed', () => {
  const layout = [item('onboarding', 0, 5)];
  assert.deepEqual(normalizeLayout(layout, widgets, true), []);
  assert.deepEqual(normalizeLayout(layout, widgets, false), layout);
});

test('normalizeLayout enforces the minimum width within the 12 columns', () => {
  assert.deepEqual(
    normalizeLayout([item('calendar', 10, 2), item('balance', 3, 20)], widgets),
    [item('calendar', 7, 5), item('balance', 0, 12)],
  );
});

test('keepUnknown puts unknown widgets back, also if the list got shorter', () => {
  const stored = [
    item('gone', 0, 4),
    item('balance', 0, 5),
    item('calendar', 5, 7),
    item('toString', 0, 4),
  ];
  const keep = (layout) => types(keepUnknown(layout, stored, widgets));

  assert.deepEqual(keep([stored[2], stored[1]]), [
    'gone',
    'calendar',
    'balance',
    'toString',
  ]);
  assert.deepEqual(keep([]), ['gone', 'toString']);
  assert.deepEqual(keepUnknown([stored[1]], [], widgets), [stored[1]]);
});

test('serializeNodes orders by row, then by column', () => {
  const nodes = [
    { id: 'c', x: 0, y: 9, w: 5 },
    { id: 'b', x: 5, y: 0, w: 7 },
    { id: 'a', x: 0, y: 0, w: 5 },
  ];
  assert.deepEqual(serializeNodes(nodes), [
    item('a', 0, 5),
    item('b', 5, 7),
    item('c', 0, 5),
  ]);
});

test('the order of widgets in different columns changes the layout, not the arrangement', () => {
  const a = [item('a', 0, 5), item('b', 0, 5), item('c', 5, 7)];
  const moved = [a[0], a[2], a[1]];
  assert.equal(isSameLayout(a, moved), false);
  assert.equal(isSameArrangement(a, moved), true);
  assert.equal(isSameArrangement(a, [a[1], a[0], a[2]]), false);
  assert.equal(isSameArrangement(a, [a[0], a[1], item('c', 6, 6)]), false);
  assert.equal(isSameArrangement(a, a.slice(1)), false);
  assert.equal(isSameArrangement(a, [a[0], a[1], item('d', 5, 7)]), false);
});

test('moveInList swaps neighbours and stops at the ends', () => {
  const layout = [item('a', 0, 5), item('b', 5, 7)];
  assert.deepEqual(types(moveInList(layout, 'b', -1)), ['b', 'a']);
  assert.equal(moveInList(layout, 'a', -1), layout);
  assert.equal(moveInList(layout, 'b', 1), layout);
});

test('arrow keys move a widget past the next one that shares a column', () => {
  const layout = [item('a', 0, 5), item('b', 5, 7), item('c', 0, 5)];
  const press = (type, key, shiftKey = false) =>
    applyKey(layout, type, { key, shiftKey }, 4);

  assert.deepEqual(types(press('c', 'ArrowUp')), ['c', 'a', 'b']);
  assert.deepEqual(types(press('a', 'ArrowDown')), ['b', 'c', 'a']);
  assert.deepEqual(types(press('b', 'ArrowUp')), ['a', 'b', 'c']);
  assert.equal(press('a', 'ArrowRight')[0].x, 1);
  assert.equal(press('a', 'ArrowLeft')[0].x, 0);
  assert.equal(press('b', 'ArrowRight')[1].x, 5);
  assert.equal(press('a', 'Enter'), null);
});

test('Shift and the arrow keys change the width within its limits', () => {
  const press = (w, key) =>
    applyKey([item('a', 5, w)], 'a', { key, shiftKey: true }, 4)?.[0].w;

  assert.equal(press(5, 'ArrowRight'), 6);
  assert.equal(press(7, 'ArrowRight'), 7);
  assert.equal(press(5, 'ArrowLeft'), 4);
  assert.equal(press(4, 'ArrowLeft'), 4);
  assert.equal(press(5, 'ArrowUp'), undefined);
});

test('newWidgetTypes lists announced widgets that were not seen', () => {
  assert.deepEqual(newWidgetTypes(widgets, []), ['calendar']);
  assert.deepEqual(newWidgetTypes(widgets, ['calendar']), []);
});

test('newWidgetTypes leaves out widgets that are not available to the user', () => {
  const registry = (available) => ({
    recharges: { minW: 3, announce: true, available: () => available },
  });

  assert.deepEqual(newWidgetTypes(registry(false), []), []);
  assert.deepEqual(newWidgetTypes(registry(true), []), ['recharges']);
});
