// Number-only build: same parser and arithmetic, without units/matrices/BigNumber (see mathInput.test.js)
import { evaluate } from 'mathjs/number';
import Decimal from 'decimal.js';

// Generous ceiling used only to normalize floating-point representation
// noise from evaluate()'s native-float math (e.g. 0.1 + 0.2 evaluates to
// 0.30000000000000004), not to enforce any field's real storage scale -
// that's validated server-side (TransactionRequest/InvestmentPriceRequest's
// decimal:0,<scale> rule). Set well above any decimal count a human would
// plausibly type by hand, so a deliberately precise value (e.g.
// 1.1111111111) is never truncated here.
const FLOAT_NOISE_CLEANUP_SCALE = 10;

/**
 * Evaluates an already normalized amount expression (dot decimal separator, no spaces).
 *
 * @param {string} input
 * @returns {{amount: number|null, rounded: boolean}} null for empty input; rounded when the value
 *   had more decimals than the cleanup ceiling
 * @throws {Error} when the input is not a valid expression or its result is not a number
 */
export function evaluateAmount(input) {
  const result = evaluate(input);

  if (typeof result === 'undefined') {
    return { amount: null, rounded: false };
  }

  // sqrt(-1), 0/0: the full build's complex result for sqrt(-1) was an error too
  if (Number.isNaN(result)) {
    throw new Error('Not a number');
  }

  const exactAmount = new Decimal(result);
  const roundedAmount = exactAmount.toDecimalPlaces(FLOAT_NOISE_CLEANUP_SCALE);

  return {
    amount: roundedAmount.toNumber(),
    rounded: !roundedAmount.equals(exactAmount),
  };
}
