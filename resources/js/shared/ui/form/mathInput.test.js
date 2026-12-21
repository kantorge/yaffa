import { test } from 'node:test';
import assert from 'node:assert/strict';
import Decimal from 'decimal.js';
import { evaluate as evaluateFull } from 'mathjs';
import { evaluate as evaluateNumber } from 'mathjs/number';
import { evaluateAmount } from './evaluateAmount.js';

// MathInput.vue uses the number-only build of mathjs (about 100 KB gzipped smaller). Its result goes
// through the same steps as in MathInput: undefined -> null, then Decimal cleanup; anything else is
// an error toast. The full build is the reference the component used before.
function outcome(evaluate, input) {
  try {
    const amount = evaluate(input);
    if (typeof amount === 'undefined') {
      return null;
    }
    return new Decimal(amount).toDecimalPlaces(10).toNumber();
  } catch {
    return 'error';
  }
}

const sameResult = [
  // amounts and arithmetic
  [
    '',
    '0',
    '12',
    '12.5',
    '-3',
    '+3',
    '.5',
    '5.',
    '1e3',
    '1.5e-2',
    '-0',
    '123456789012.34',
  ],
  [
    '0.1+0.2',
    '1/3',
    '10/3*3',
    '1/3+1/3+1/3',
    '19.99*3',
    '1234.56+789.01-0.57',
    '(100-15)*1.27',
  ],
  [
    '2*(3+4)',
    '2(3+4)',
    '(1+2)(3+4)',
    '3 / 4 / 5',
    '-(-5)',
    '--5',
    '2^10',
    '2^-1',
    '1.12345678901',
  ],
  [
    '1e-11',
    '0.30000000000000004',
    '5/0',
    '-5/0',
    '0/0',
    '1e400',
    '7 mod 2',
    '7%2',
    '-7 mod 3',
  ],
  // percentages
  ['50%', '100+10%', '100-10%', '10%*200', '200*10%'],
  // functions and constants
  [
    'sqrt(16)',
    'abs(-5)',
    'round(2.567, 2)',
    'floor(2.5)',
    'ceil(2.1)',
    'max(1,5,3)',
    'min(1,5)',
  ],
  [
    'sum(1,2,3)',
    'mean(1,2,3)',
    '5!',
    'pow(2,3)',
    'hypot(3,4)',
    'pi',
    'e',
    '3pi',
    'log(100,10)',
  ],
  ['a=5', 'f(x)=x^2; f(3)', '5 > 3 ? 10 : 20', '"5"', '0x10', '0b101'],
  // errors
  [
    'abc',
    '1+',
    '()',
    '1..2',
    '2**3',
    '1_000',
    'true',
    '1==1',
    '[1,2]',
    '2 inch',
    'i',
    '1;2',
  ],
].flat();

test('evaluates amounts and expressions exactly like the full mathjs build', () => {
  for (const input of sameResult) {
    assert.deepStrictEqual(
      outcome(evaluateNumber, input),
      outcome(evaluateFull, input),
      `input: ${JSON.stringify(input)}`,
    );
  }
});

test('differs from the full build only for units, big numbers, matrices and complex results', () => {
  const differences = {
    '5 cm / 1 mm': [50, 'error'],
    'bignumber(5)': [5, 'error'],
    'det([1,2;3,4])': [-2, 'error'],
    // NaN, as 0/0 already gives with both builds
    'sqrt(-1)': ['error', NaN],
  };

  for (const [input, [full, number]] of Object.entries(differences)) {
    assert.deepStrictEqual(outcome(evaluateFull, input), full, input);
    assert.deepStrictEqual(outcome(evaluateNumber, input), number, input);
  }
});

test('MathInput rejects results that are not a number, so the field keeps its previous value', () => {
  assert.deepStrictEqual(evaluateAmount('sqrt(16)'), {
    amount: 4,
    rounded: false,
  });
  assert.deepStrictEqual(evaluateAmount('19.99*3'), {
    amount: 59.97,
    rounded: false,
  });
  assert.deepStrictEqual(evaluateAmount('1.123456789012'), {
    amount: 1.123456789,
    rounded: true,
  });
  assert.deepStrictEqual(evaluateAmount(''), { amount: null, rounded: false });
  for (const input of ['sqrt(-1)', '0/0', 'abc']) {
    assert.throws(() => evaluateAmount(input), input);
  }
});
