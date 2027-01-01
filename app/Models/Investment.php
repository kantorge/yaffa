<?php

namespace App\Models;

use App\Casts\DecimalCast;
use App\Http\Traits\ModelOwnedByUserTrait;
use Brick\Math\BigDecimal;
use Database\Factories\InvestmentFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * App\Models\Investment
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $symbol
 * @property string|null $isin
 * @property string|null $comment
 * @property bool $active
 * @property bool $auto_update
 * @property string|null $investment_price_provider
 * @property BigDecimal $provider_price_factor
 * @property int $investment_group_id
 * @property int $currency_id
 * @property array<string, mixed>|null $provider_settings
 * @property array<string, mixed>|null $provider_credentials
 * @property \Illuminate\Support\Carbon|null $last_price_fetch_attempted_at
 * @property \Illuminate\Support\Carbon|null $last_price_fetch_succeeded_at
 * @property \Illuminate\Support\Carbon|null $last_price_fetch_error_at
 * @property string|null $last_price_fetch_error_message
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Currency $currency
 * @property-read string|null $investment_price_provider_name
 * @property-read InvestmentGroup $investmentGroup
 * @property-read Collection|InvestmentPrice[] $investmentPrices
 * @property-read int|null $investment_prices_count
 * @property-read User $user
 * @method static Builder|Investment active()
 * @method static InvestmentFactory factory(...$parameters)
 * @method static Builder|Investment newModelQuery()
 * @method static Builder|Investment newQuery()
 * @method static Builder|Investment query()
 * @method static Builder|Investment whereActive($value)
 * @method static Builder|Investment whereAutoUpdate($value)
 * @method static Builder|Investment whereComment($value)
 * @method static Builder|Investment whereCreatedAt($value)
 * @method static Builder|Investment whereCurrencyId($value)
 * @method static Builder|Investment whereId($value)
 * @method static Builder|Investment whereInvestmentGroupId($value)
 * @method static Builder|Investment whereInvestmentPriceProvider($value)
 * @method static Builder|Investment whereIsin($value)
 * @method static Builder|Investment whereName($value)
 * @method static Builder|Investment whereSymbol($value)
 * @method static Builder|Investment whereUpdatedAt($value)
 * @method static Builder|Investment whereUserId($value)
 * @property-read Collection<int, TransactionDetailInvestment> $transactionDetailInvestment
 * @property-read int|null $transaction_detail_investment_count
 * @property-read Collection<int, Transaction> $transactions
 * @property-read int|null $transactions_count
 * @property-read Collection<int, Transaction> $transactionsBasic
 * @property array<int, array{date: string, quantity: float, schedule: float}>|null $quantities
 * @property float|null $current_quantity
 * @property float|null $latest_price
 * @property string|null $price Decimal string, set by InvestmentService::getSummary()
 * @property string $quantity Decimal string, set by InvestmentService::getSummary()
 * @property-read int|null $transactions_basic_count
 * @property-read Collection<int, Transaction> $transactionsScheduled
 * @property-read int|null $transactions_scheduled_count
 * @method static Builder<static>|Investment whereProviderSettings($value)
 * @method static Builder<static>|Investment whereLastPriceFetchAttemptedAt($value)
 * @method static Builder<static>|Investment whereLastPriceFetchSucceededAt($value)
 * @method static Builder<static>|Investment whereLastPriceFetchErrorAt($value)
 * @method static Builder<static>|Investment whereLastPriceFetchErrorMessage($value)
 * @mixin Eloquent
 */
#[Unguarded]
#[Fillable('name', 'symbol', 'isin', 'comment', 'active', 'auto_update', 'investment_group_id', 'currency_id', 'investment_price_provider', 'provider_price_factor', 'provider_settings', 'last_price_fetch_attempted_at', 'last_price_fetch_succeeded_at', 'last_price_fetch_error_at', 'last_price_fetch_error_message')]
#[Appends('investment_price_provider_name')]
class Investment extends Model
{
    use HasFactory;
    use ModelOwnedByUserTrait;

    /**
     * Multipliers from the unit a provider quotes in to the investment currency:
     * main unit, 1/100 (e.g. GBX pence) and 1/1000 (e.g. Kuwaiti fils).
     */
    public const array PROVIDER_PRICE_FACTORS = ['1', '0.01', '0.001'];

    /** @var array<string, mixed> */
    public array $provider_credentials = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'provider_price_factor' => '1',
    ];

    /**
     * Scope a query to only include active investments.
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function transactionDetailInvestment(): HasMany
    {
        return $this->hasMany(TransactionDetailInvestment::class);
    }

    public function transactions(): HasManyThrough
    {
        return $this->hasManyThrough(
            Transaction::class,
            TransactionDetailInvestment::class,
            'investment_id',
            'config_id',
            'id',
            'id',
        )
            ->where(
                'config_type',
                'investment'
            );
    }

    public function transactionsBasic(): HasManyThrough
    {
        return $this->hasManyThrough(
            Transaction::class,
            TransactionDetailInvestment::class,
            'investment_id',
            'config_id',
            'id',
            'id',
        )
            ->where('schedule', false)
            ->where(
                'config_type',
                'investment'
            );
    }

    public function transactionsScheduled(): HasManyThrough
    {
        return $this->hasManyThrough(
            Transaction::class,
            TransactionDetailInvestment::class,
            'investment_id',
            'config_id',
            'id',
            'id',
        )
            ->isSchedule()
            ->where(
                'config_type',
                'investment'
            );
    }

    public function investmentPrices(): HasMany
    {
        return $this->hasMany(InvestmentPrice::class);
    }

    public function investmentGroup(): BelongsTo
    {
        return $this->belongsTo(InvestmentGroup::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'auto_update' => 'boolean',
            'provider_price_factor' => DecimalCast::class . ':6',
            'provider_settings' => 'array',
            'last_price_fetch_attempted_at' => 'datetime',
            'last_price_fetch_succeeded_at' => 'datetime',
            'last_price_fetch_error_at' => 'datetime',
        ];
    }

    /**
     * Convert a price as quoted by the provider (e.g. pence) to the investment currency (e.g. pounds).
     */
    public function convertProviderPrice(float $price): float
    {
        if ($this->provider_price_factor->isEqualTo(1)) {
            return $price;
        }

        // A string cast would cut the float to 14 significant digits, json_encode() keeps all of them
        return BigDecimal::of(json_encode($price, JSON_THROW_ON_ERROR))
            ->multipliedBy($this->provider_price_factor)
            ->toFloat();
    }

    public function getInvestmentPriceProviderNameAttribute(): ?string
    {
        // If the price provider is not set, return null
        if (! $this->investment_price_provider) {
            return null;
        }

        $registry = app(\App\Services\InvestmentPriceProviderRegistry::class);

        if ($registry->has($this->investment_price_provider)) {
            $metadata = $registry->getMetadata($this->investment_price_provider);

            return $metadata['displayName'];
        }

        return null;
    }

    /**
     * Return all available price providers with all their details.
     */
    public function getAllInvestmentPriceProviders(): array
    {
        $registry = app(\App\Services\InvestmentPriceProviderRegistry::class);

        return $registry->getAllMetadata();
    }
}
