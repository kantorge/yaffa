<?php

namespace App\Http\View\Composers;

use App\Enums\TransactionType;
use App\Http\Traits\CurrencyTrait;
use App\Services\InflationAdjustmentService;
use Illuminate\Support\Facades\Auth;
use Laracasts\Utilities\JavaScript\JavaScriptFacade;

class JavaScriptVariablesComposer
{
    use CurrencyTrait;

    /**
     * Bind data to the view as JavaScript variables.
     */
    public function compose(): void
    {
        $payload = [
            'YAFFA' => [
                'config' => [
                    // This type of restriction is implemented primarily on server-side, but the UI can also adapt in some cases
                    'sandbox_mode' => config('yaffa.sandbox_mode'),
                    // Server-side dates (e.g. token expiry) are interpreted in this timezone
                    'timezone' => config('app.timezone'),
                    // Transaction types for frontend usage
                    'transactionTypes' => TransactionType::all(),
                    // Date presets for date range pickers
                    'datePresets' => config('yaffa.account_date_presets', []),
                    // Translations are loaded from a cached file, see translationsLocale()
                ],
                'userSettings' => [],
            ],
        ];

        $user = Auth::user();
        if ($user) {
            $payload['YAFFA']['userSettings'] = [
                'baseCurrency' => $this->getBaseCurrency(),
                'language' => $user->language,
                'locale' => $user->locale,
                'start_date' => $user->start_date,
                'end_date' => $user->end_date,
                'account_details_date_range' => $user->account_details_date_range,
                'auto_merge_standard_transaction_items' => $user->auto_merge_standard_transaction_items,
                'recharge_start_date' => $user->recharge_start_date?->format('Y-m-d'),
                // Yearly factors for showing past amounts in recent prices (null without recorded rates)
                'inflation' => app(InflationAdjustmentService::class)->forUser($user),
            ];
        }

        JavaScriptFacade::put($payload);
    }

    /**
     * The language whose lang/*.json the frontend gets as window.YAFFA.config.translations
     * (from the "translations/<lang>.js" build asset, see vite.config.mjs): the app locale's
     * file, otherwise the fallback locale's, otherwise none.
     */
    public static function translationsLocale(): ?string
    {
        foreach ([app()->getLocale(), config('app.fallback_locale')] as $locale) {
            if ($locale && is_readable(lang_path($locale . '.json'))) {
                return $locale;
            }
        }

        return null;
    }
}
