<?php

namespace App\Http\Traits;

use App\Models\Investment;
use Brick\Math\BigDecimal;
use Illuminate\Validation\Rule;

/**
 * For form requests that accept a provider_price_factor.
 */
trait NormalizesProviderPriceFactor
{
    protected function providerPriceFactorRules(): array
    {
        // 'numeric' also rejects a JSON true, which Rule::in() would cast to '1'
        return ['bail', 'sometimes', 'required', 'numeric', Rule::in(Investment::PROVIDER_PRICE_FACTORS)];
    }

    /**
     * Replace any numerically equal form of a supported factor (e.g. the API's own "0.010000") with the
     * supported one. Everything else is left unchanged for validation to reject.
     */
    protected function normalizeProviderPriceFactor(): void
    {
        $value = $this->input('provider_price_factor');

        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return;
        }

        // The limits on length and exponent keep input like "1e999999999" from exhausting the memory
        $value = (string) $value;
        if (mb_strlen($value) > 50 || ! preg_match('/^\+?(\d+\.?\d*|\.\d+)(e[+-]?\d{1,2})?$/iD', $value)) {
            return;
        }

        $number = BigDecimal::of($value);

        foreach (Investment::PROVIDER_PRICE_FACTORS as $factor) {
            if ($number->isEqualTo($factor)) {
                $this->merge(['provider_price_factor' => $factor]);

                return;
            }
        }
    }
}
