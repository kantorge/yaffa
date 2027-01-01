<?php

namespace App\Models;

use App\Casts\DecimalCast;
use App\Casts\MoneyCast;
use App\Exceptions\CurrencyRateConversionException;
use App\Http\Traits\CurrencyTrait;
use App\Http\Traits\ModelOwnedByUserTrait;
use Brick\Math\BigDecimal;
use Brick\Money\Exception\UnknownCurrencyException;
use Brick\Money\Currency as BrickCurrency;
use Brick\Money\Money;
use Carbon\Carbon;
use Database\Factories\CurrencyFactory;
use Exception;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Model as Eloquent;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Kantorge\CurrencyExchangeRates\Facades\CurrencyExchangeRates;

/**
 * App\Models\Currency
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $iso_code
 * @property bool|null $base
 * @property bool $auto_update
 * @property int|null $generic_decimal_precision
 * @property int|null $detailed_decimal_precision
 * @property Money|null $recharge_tolerance
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User $user
 * @method static Builder|Currency autoUpdate()
 * @method static Builder|Currency base()
 * @method static CurrencyFactory factory(...$parameters)
 * @method static Builder|Currency newModelQuery()
 * @method static Builder|Currency newQuery()
 * @method static Builder|Currency notBase()
 * @method static Builder|Currency query()
 * @method static Builder|Currency whereAutoUpdate($value)
 * @method static Builder|Currency whereBase($value)
 * @method static Builder|Currency whereCreatedAt($value)
 * @method static Builder|Currency whereId($value)
 * @method static Builder|Currency whereIsoCode($value)
 * @method static Builder|Currency whereName($value)
 * @method static Builder|Currency whereNumDigits($value)
 * @method static Builder|Currency whereUpdatedAt($value)
 * @method static Builder|Currency whereUserId($value)
 * @mixin Eloquent
 * @mixin \Eloquent
 */
#[Fillable('name', 'iso_code', 'base', 'auto_update', 'generic_decimal_precision', 'detailed_decimal_precision', 'recharge_tolerance')]
#[Hidden('recharge_tolerance')]
class Currency extends Model
{
    use CurrencyTrait;
    use HasFactory;
    use ModelOwnedByUserTrait;

    /** Decimal places of the recharge_tolerance column. */
    private const int RECHARGE_TOLERANCE_SCALE = 4;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base' => 'boolean',
            'auto_update' => 'boolean',
            'generic_decimal_precision' => 'integer',
            'detailed_decimal_precision' => 'integer',
            'recharge_tolerance' => MoneyCast::class . ':' . self::RECHARGE_TOLERANCE_SCALE . ',asCurrency',
        ];
    }

    /**
     * The "booted" method of the model.
     * Automatically invalidate user currency cache when currencies change.
     */
    protected static function booted(): void
    {
        // Invalidate cache when currency is created, updated, or deleted
        static::saved(function ($currency) {
            Cache::forget($currency->getCurrenciesCacheKey($currency->user_id));
        });

        static::deleted(function ($currency) {
            Cache::forget($currency->getCurrenciesCacheKey($currency->user_id));
        });
    }

    /**
     * Get the user that owns this currency.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Create a scope for the query to only return base currencies.
     */
    #[Scope]
    protected function base(Builder $query): Builder
    {
        return $query->where('base', true);
    }

    /**
     * Create a scope for the query to only return currencies that are not base currencies.
     */
    #[Scope]
    protected function notBase(Builder $query): Builder
    {
        return $query->whereNull('base');
    }

    /**
     * Create a scope for the query to only return currencies that are set to be automatically updated.
     */
    #[Scope]
    protected function autoUpdate(Builder $query): Builder
    {
        return $query->where('auto_update', true);
    }

    /**
     * Get the latest currency rate for this currency, compared to the base currency.
     * If no currency rate exists, return null.
     */
    public function rate(): ?float
    {
        $baseCurrency = $this->baseCurrency();
        if ($baseCurrency === null || $baseCurrency->id === $this->id) {
            return null;
        }

        // Get the last known currency rate for this currency, compared to the base currency.
        $rate = CurrencyRate::where('from_id', $this->id)
            ->where('to_id', $baseCurrency->id)
            ->latest('date')
            ->first();

        return $rate instanceof CurrencyRate ? DecimalCast::toFloat($rate->rate) : null;
    }

    /**
     * Get the base currency of the same user who owns this currency.
     * Delegates to CurrencyTrait for cached lookup.
     */
    public function baseCurrency(): ?Currency
    {
        return $this->getBaseCurrency($this->user_id);
    }

    /**
     * Get and save the currency rates for this currency against the base currency.
     *
     * @throws CurrencyRateConversionException
     * @throws Exception
     */
    public function retrieveCurrencyRateToBase(?Carbon $dateFrom = null): void
    {
        $baseCurrency = $this->baseCurrency();

        // This should never happen, as the base currency falls back to the first currency created by the user.
        if ($baseCurrency === null) {
            throw new CurrencyRateConversionException('Base currency not found');
        }

        if ($baseCurrency->id === $this->id) {
            throw new CurrencyRateConversionException('Currency is the same as the base currency');
        }

        $date = Carbon::parse('yesterday');
        if (!$dateFrom) {
            $dateFrom = Carbon::parse('yesterday');
        }

        $currencyApi = CurrencyExchangeRates::create();

        // Verify that both currencies are supported by the API.
        if (!$currencyApi->isCurrencySupported($this->iso_code) || !$currencyApi->isCurrencySupported($baseCurrency->iso_code)) {
            throw new CurrencyRateConversionException('One or more of the currencies are not supported by the API');
        }

        $apiData = $currencyApi->getTimeSeries(
            $dateFrom,
            $date,
            $this->iso_code,
            [$baseCurrency->iso_code]
        );

        // If rates is not an array with at least one element, throw an exception.
        if (!is_array($apiData) || empty($apiData)) {
            throw new CurrencyRateConversionException('No data returned from the API');
        }

        $validRates = [];

        foreach ($apiData as $date => $rate) {
            $sanitizedRate = (float) $rate[$baseCurrency->iso_code];

            // Check if the rate is within the valid range.
            if ($sanitizedRate <= 0 || $sanitizedRate >= 9999999999.9999999999) {
                throw new CurrencyRateConversionException('Currency rate is out of the valid range');
            }

            $validRates[$date] = $sanitizedRate;
        }

        // Save the rates to the database
        foreach ($validRates as $date => $sanitizedRate) {
            CurrencyRate::updateOrCreate(
                [
                    'from_id' => $this->id,
                    'to_id' => $baseCurrency->id,
                    'date' => $date,
                ],
                [
                    'rate' => $sanitizedRate,
                ]
            );
        }
    }

    /**
     * Get all the missing currency rates for this currency.
     * @throws CurrencyRateConversionException
     */
    public function retrieveMissingCurrencyRateToBase(): void
    {
        $baseCurrency = $this->baseCurrency();

        // This should never happen, as the base currency falls back to the first currency created by the user.
        if ($baseCurrency === null) {
            throw new CurrencyRateConversionException('Base currency not found');
        }

        if ($baseCurrency->id === $this->id) {
            throw new CurrencyRateConversionException('Currency is the same as the base currency');
        }

        // Get the latest date for this currency, compared to the base currency.
        $rate = CurrencyRate::where('from_id', $this->id)
            ->where('to_id', $baseCurrency->id)
            ->latest('date')
            ->first();

        $this->retrieveCurrencyRateToBase(
            $rate->date ?? Carbon::parse('30 days ago') // Fallback to last 30 days
        );
    }

    /**
     * How far from zero the balance of a settled claim may be, in this currency.
     */
    public function rechargeTolerance(): BigDecimal
    {
        return ($this->recharge_tolerance?->getAmount() ?? $this->defaultRechargeTolerance())->strippedOfTrailingZeros();
    }

    /**
     * One unit of the last decimal place that amounts are shown with, e.g. 0.01 with two decimals.
     * Without a precision setting, the usual one of the currency applies.
     */
    public function defaultRechargeTolerance(): BigDecimal
    {
        $decimals = $this->generic_decimal_precision;

        if ($decimals === null) {
            try {
                $decimals = BrickCurrency::of($this->iso_code)->getDefaultFractionDigits();
            } catch (UnknownCurrencyException) {
                // Currencies are user-defined, so the code may not exist
                $decimals = 2;
            }
        }

        return BigDecimal::ofUnscaledValue(1, min($decimals, self::RECHARGE_TOLERANCE_SCALE));
    }

    /**
     * The currency of this model's own money attributes, for MoneyCast.
     */
    public function asCurrency(): self
    {
        return $this;
    }

    public function setToBase(): bool
    {
        $baseCurrency = $this->baseCurrency();

        if ($baseCurrency->id === $this->id) {
            return false;
        }

        try {
            DB::beginTransaction();

            // Update all currencies for this user to not be base
            Currency::where('user_id', $this->user->id)
                ->update(['base' => null]);

            // Set this currency as base
            $this->base = true;
            $this->save();

            DB::commit();

            // Clear currency cache (bulk update doesn't trigger model events)
            Cache::forget($this->getCurrenciesCacheKey($this->user->id));

            // Clear currency rates cache
            Cache::forget($this->getAllCurrencyRatesByMonthCacheKey($this->user->id));
        } catch (Exception $e) {
            DB::rollback();
            return false;
        }

        return true;
    }
}
