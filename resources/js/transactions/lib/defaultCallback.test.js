import assert from 'node:assert/strict';
import test from 'node:test';
import { defaultCallback } from './defaultCallback.js';

const origin = 'https://yaffa.test';
const from = (action, search, path) =>
  defaultCallback({
    action,
    search,
    origin,
    referrer: path ? origin + path : '',
  });

test('the callback of the link wins', () => {
  assert.equal(from('edit', '?callback=show', '/account-entity/1'), 'show');
});

test('the menu starts another new transaction', () => {
  assert.equal(from('create', '', '/account-entity/1'), 'create');
  assert.equal(from('create', '?transaction_type=deposit', '/'), 'create');
});

test('a form opened from a page returns to it', () => {
  assert.equal(from('create', '?account_from=1', '/account/history/1'), 'back');
  assert.equal(from('edit', '', '/account/history/1'), 'back');
  assert.equal(from('enter', '', '/reports/schedules'), 'back');
  assert.equal(from('edit', '', '/transactions/5/show'), 'back');
});

test('without a page to return to, it never points back', () => {
  assert.equal(from('edit', '', null), 'show');
  assert.equal(from('clone', '', '/transactions/create/standard'), 'create');
  assert.equal(from('replace', '', '/transactions/5/edit'), 'show');
  assert.equal(from('create', '?account_from=1', '/login'), 'create');
  assert.equal(
    defaultCallback({
      action: 'edit',
      search: '',
      origin,
      referrer: 'https://example.com/',
    }),
    'show',
  );
});
