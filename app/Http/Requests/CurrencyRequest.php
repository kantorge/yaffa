<?php

namespace App\Http\Requests;

use App\Models\Currency;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * @property Currency $currency
 * @property string $iso_code
 */
class CurrencyRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     * Pass ID to unique check, if it exists in request
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'min:' . self::DEFAULT_STRING_MIN_LENGTH,
                'max:' . self::DEFAULT_STRING_MAX_LENGTH,
                Rule::unique('currencies')->where(fn ($query) => $query
                    ->where('user_id', $this->user()->id)
                    ->when($this->currency, fn ($query) => $query->where('id', '!=', $this->currency->id))),
            ],
            'iso_code' => [
                'required',
                'string',
                // A code that Intl.NumberFormat accepts: anything else breaks the display of amounts
                'regex:/^[A-Z]{3}$/',
                Rule::unique('currencies')->where(fn ($query) => $query
                    ->where('user_id', $this->user()->id)
                    ->when($this->currency, fn ($query) => $query->where('id', '!=', $this->currency->id))),
            ],
            'auto_update' => [
                'boolean',
            ],
            'generic_decimal_precision' => [
                'nullable',
                'integer',
                'min:0',
                // Display floor must never exceed STORAGE_SCALE.AMOUNT (resources/js/shared/lib/money/scale.js),
                // or Intl.NumberFormat throws when minimumFractionDigits > maximumFractionDigits.
                'max:4',
            ],
            'detailed_decimal_precision' => [
                'nullable',
                'integer',
                'min:0',
                // Display floor must never exceed STORAGE_SCALE.PRICE (resources/js/shared/lib/money/scale.js),
                // or Intl.NumberFormat throws when minimumFractionDigits > maximumFractionDigits.
                'max:10',
            ],
            'recharge_tolerance' => [
                'nullable',
                'numeric',
                'decimal:0,4',
                'min:0',
                // DECIMAL(12,4)
                'max:99999999.9999',
            ],
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Ensure that checkbox values are available
        $this->merge([
            'base' => $this->base ?? null,
            'auto_update' => $this->auto_update ?? 0,
        ]);

        // Make ISO code uppercase
        $this->merge([
            'iso_code' => Str::upper($this->iso_code),
        ]);
    }
}
