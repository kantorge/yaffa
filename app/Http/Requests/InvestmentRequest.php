<?php

namespace App\Http\Requests;

use App\Http\Traits\NormalizesProviderPriceFactor;
use App\Models\Investment;
use App\Models\TransactionDetailInvestment;
use App\Services\InvestmentProviderSettingsResolver;
use Closure;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * @property Investment $investment
 */
class InvestmentRequest extends FormRequest
{
    use NormalizesProviderPriceFactor;

    public function rules(): array
    {
        // Get all available investment price providers from Investment modell and add them to the validation rules
        // Only array keys are used in the validation rules
        $investmentPriceProviders = array_keys(
            App::make(Investment::class)->getAllInvestmentPriceProviders()
        );

        $providerKey = $this->input('investment_price_provider');
        $providerSettingsRules = app(InvestmentProviderSettingsResolver::class)->rules($providerKey);

        return [
            'name' => [
                'required',
                'min:' . self::DEFAULT_STRING_MIN_LENGTH,
                'max:' . self::DEFAULT_STRING_MAX_LENGTH,
                Rule::unique('investments')->where(fn ($query) => $query
                    ->where('user_id', $this->user()->id)
                    ->when($this->investment, fn ($query) => $query->where('id', '!=', $this->investment->id))),
            ],
            'symbol' => [
                'required',
                'min:' . self::DEFAULT_STRING_MIN_LENGTH,
                'max:' . self::DEFAULT_STRING_MAX_LENGTH,
                Rule::unique('investments')->where(fn ($query) => $query
                    ->where('user_id', $this->user()->id)
                    ->when($this->investment, fn ($query) => $query->where('id', '!=', $this->investment->id))),
            ],
            'isin' => [
                'nullable',
                'min:12',
                'max:12',
                Rule::unique('investments')->where(fn ($query) => $query
                    ->where('user_id', $this->user()->id)
                    ->when($this->investment, fn ($query) => $query->where('id', '!=', $this->investment->id))),
            ],
            'comment' => [
                'nullable',
                'max:' . self::DEFAULT_STRING_MAX_LENGTH,
            ],
            'active' => [
                'boolean',
            ],
            'auto_update' => [
                'boolean',
            ],
            'investment_group_id' => [
                'required',
                Rule::exists('investment_groups', 'id')->where(fn ($query) => $query->where('user_id', Auth::user()->id)),
            ],
            'currency_id' => [
                'required',
                Rule::exists('currencies', 'id')->where(fn ($query) => $query->where('user_id', Auth::user()->id)),
                // Price is cast to the investment's currency (MoneyCast) while
                // commission/tax/dividend are cast to the account's - changing the
                // investment's currency after it's been used would silently mismatch every
                // existing transaction's stored price against a currency it was never
                // recorded in.
                function (string $attribute, mixed $value, Closure $fail): void {
                    $investment = $this->route('investment');

                    if (!$investment instanceof Investment) {
                        return;
                    }

                    if ((int) $value === (int) $investment->currency_id) {
                        return;
                    }

                    $used = TransactionDetailInvestment::where('investment_id', $investment->id)->exists();

                    if ($used) {
                        $fail(__('The currency cannot be changed because this investment is already used in a transaction.'));
                    }
                },
            ],
            'investment_price_provider' => [
                'nullable',
                'required_if_accepted:auto_update',
                Rule::in($investmentPriceProviders),
            ],
            'provider_price_factor' => $this->providerPriceFactorRules(),
            ...$providerSettingsRules,
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Check for checkboxes and dropdown empty values
        $payload = [
            'active' => $this->active ?? 0,
            'auto_update' => $this->auto_update ?? 0,
            'investment_price_provider' => $this->investment_price_provider ?? null,
        ];

        if ($this->has('provider_settings')) {
            $resolver = app(InvestmentProviderSettingsResolver::class);
            $providerKey = $this->investment_price_provider ?? null;

            $payload['provider_settings'] = $resolver->normalize(
                $providerKey,
                $this->input('provider_settings'),
            );
        }

        $this->merge($payload);

        $this->normalizeProviderPriceFactor();
        $this->resetProviderPriceFactor();
    }

    /**
     * The factor belongs to the selected provider: without a provider it is always 1, and a changed
     * provider does not inherit it. An invalid factor is left in place, so validation rejects it.
     */
    private function resetProviderPriceFactor(): void
    {
        $providerKey = $this->input('investment_price_provider');
        $investment = $this->route('investment');
        $storedProviderKey = $investment instanceof Investment ? $investment->investment_price_provider : null;

        $reset = $this->has('provider_price_factor')
            ? ! $providerKey && in_array($this->input('provider_price_factor'), Investment::PROVIDER_PRICE_FACTORS, true)
            : ! $providerKey || $providerKey !== $storedProviderKey;

        if ($reset) {
            $this->merge(['provider_price_factor' => '1']);
        }
    }
}
