import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
  changedAssignments,
  isModelAvailable,
  mergeAssignments,
  providerLabel,
} from './aiProviders.js';

const catalogue = {
  openai: { name: 'OpenAI', models: { old: { supported: false } } },
  custom: { name: 'Custom', custom_models: true, models: [] },
};

test('a provider without a name is labelled by what it is', () => {
  const config = { name: null, provider: 'openai', model: 'old' };

  assert.equal(providerLabel(config, catalogue), 'OpenAI, old');
  assert.equal(providerLabel({ ...config, name: 'Home' }, catalogue), 'Home');
});

test('only removed models are unavailable', () => {
  const available = (provider, model) =>
    isModelAvailable({ provider, model }, catalogue);

  assert.equal(available('openai', 'old'), true);
  assert.equal(available('openai', 'gone'), false);
  assert.equal(available('custom', 'anything'), true);
  assert.equal(available('removed', 'old'), false);
});

test('only changed assignments are sent', () => {
  assert.deepEqual(
    changedAssignments(
      { ocr: 'tesseract', a: null, b: 2 },
      { ocr: 'tesseract', a: 1, b: 2 },
    ),
    { a: null },
  );
});

test('a reload keeps unsaved choices, but not those of deleted providers', () => {
  assert.deepEqual(
    mergeAssignments(
      { ocr: 'tesseract', a: 1, b: 2, c: 3 },
      { ocr: null, a: null, b: null, c: 3 },
      { ocr: null, a: null, b: null, c: null },
      [{ id: 1 }],
    ),
    { ocr: 'tesseract', a: 1, b: null, c: null },
  );
});
