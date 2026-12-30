import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  matchesVerdictFilter,
  toggleVerdictFilter,
  verdictLabels,
} from './verdictLabels.js';

const account = (verdict, plan = {}) => ({
  plan: { included: true, credit_line: false, ...plan },
  verdict,
});
const notReviewed = account(null, { included: false });
const gap = account({ type: 'gap', below_zero_month: '2027-01-01' });
const provisionalBand = account({ type: 'within_band', provisional: true });

test('labels an account the way its badges do', () => {
  assert.deepEqual(verdictLabels(gap), ['gap']);
  assert.deepEqual(
    verdictLabels(account({ type: 'gap', below_zero_month: null })),
    ['below_buffer'],
  );
  assert.deepEqual(
    verdictLabels(
      account(
        { type: 'gap', below_zero_month: '2027-01-01' },
        { credit_line: true },
      ),
    ),
    ['over_limit'],
  );
  assert.deepEqual(verdictLabels(provisionalBand), [
    'within_band',
    'provisional',
  ]);
  assert.deepEqual(verdictLabels(notReviewed), ['not_reviewed']);
  assert.deepEqual(verdictLabels(account(null)), []);
});

test('the default hides only the accounts that are not reviewed', () => {
  assert.equal(matchesVerdictFilter(gap, ['reviewed']), true);
  assert.equal(matchesVerdictFilter(account(null), ['reviewed']), true);
  assert.equal(matchesVerdictFilter(notReviewed, ['reviewed']), false);
});

test('an account matches when any of its labels is selected', () => {
  assert.equal(matchesVerdictFilter(provisionalBand, ['provisional']), true);
  assert.equal(
    matchesVerdictFilter(provisionalBand, ['gap', 'within_band']),
    true,
  );
  assert.equal(matchesVerdictFilter(provisionalBand, ['gap']), false);
});

test('toggling keeps the selection meaningful', () => {
  assert.deepEqual(toggleVerdictFilter(['reviewed'], 'gap'), ['gap']);
  assert.deepEqual(toggleVerdictFilter(['gap'], 'provisional'), [
    'gap',
    'provisional',
  ]);
  assert.deepEqual(toggleVerdictFilter(['gap'], 'gap'), ['reviewed']);
  assert.deepEqual(toggleVerdictFilter(['reviewed'], 'reviewed'), ['reviewed']);
  // Everything, then only the ones that are not reviewed
  assert.deepEqual(toggleVerdictFilter(['reviewed'], 'not_reviewed'), [
    'reviewed',
    'not_reviewed',
  ]);
  assert.deepEqual(
    toggleVerdictFilter(['reviewed', 'not_reviewed'], 'reviewed'),
    ['not_reviewed'],
  );
  assert.deepEqual(toggleVerdictFilter(['gap', 'not_reviewed'], 'reviewed'), [
    'not_reviewed',
    'reviewed',
  ]);
});
