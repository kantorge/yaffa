<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\TransactionType as TransactionTypeEnum;
use Brick\Money\Money;
use Carbon\Carbon;
use Database\Factories\AccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Model as Eloquent;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Collection as IlluminateCollection;
use Illuminate\Support\Facades\DB;

/**
 * App\Models\Account
 *
 * @property int $id
 * @property-read Money $opening_balance
 * @property-write Money|string|int|float $opening_balance
 * @property Money|null $cash_band_min
 * @property Money|null $cash_band_max
 * @property bool $cash_plan_included
 * @property bool $cash_plan_credit_line
 * @property int $account_group_id
 * @property int $currency_id
 * @property string|null $default_date_range
 * @property-read AccountGroup $accountGroup
 * @property-read Collection|Category[] $categoryPreference
 * @property-read int|null $category_preference_count
 * @property-read AccountEntity|null $config
 * @property-read Currency $currency
 * @property-read Collection|Category[] $deferredCategories
 * @property-read int|null $deferred_categories_count
 * @property-read Collection|Category[] $preferredCategories
 * @property-read int|null $preferred_categories_count
 * @property-read Collection|TransactionDetailStandard[] $transactionDetailStandardFrom
 * @property-read int|null $transaction_detail_standard_from_count
 * @property-read Collection|TransactionDetailStandard[] $transactionDetailStandardTo
 * @property-read int|null $transaction_detail_standard_to_count
 * @property-read Collection|Transaction[] $transactionsFrom
 * @property-read int|null $transactions_from_count
 * @property-read Collection|Transaction[] $transactionsTo
 * @property-read int|null $transactions_to_count
 * @property-read User|null $user
 * @method static Builder|AccountEntity accounts()
 * @method static Builder|AccountEntity active()
 * @method static AccountFactory factory(...$parameters)
 * @method static Builder|Account newModelQuery()
 * @method static Builder|Account newQuery()
 * @method static Builder|AccountEntity payees()
 * @method static Builder|Account query()
 * @method static Builder|Account whereAccountGroupId($value)
 * @method static Builder|Account whereCurrencyId($value)
 * @property int|null $preferred_file_import_profile_id
 * @method static Builder|Account whereId($value)
 * @method static Builder|Account whereOpeningBalance($value)
 * @mixin Eloquent
 * @method static Builder<static>|Account whereDefaultDateRange($value)
 * @mixin \Eloquent
 */
#[Table(key: 'id')]
#[WithoutTimestamps]
#[Unguarded]
#[Fillable('opening_balance', 'cash_band_min', 'cash_band_max', 'cash_plan_included', 'cash_plan_credit_line', 'account_group_id', 'currency_id', 'default_date_range', 'preferred_file_import_profile_id')]
class Account extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'opening_balance' => MoneyCast::class . ':10,resolveOpeningBalanceCurrency',
            'cash_band_min' => MoneyCast::class . ':10,resolveOpeningBalanceCurrency',
            'cash_band_max' => MoneyCast::class . ':10,resolveOpeningBalanceCurrency',
            'cash_plan_included' => 'boolean',
            'cash_plan_credit_line' => 'boolean',
        ];
    }

    /**
     * A band is only meaningful for the way the cash plan treats the account and in the account's
     * currency, so changing either clears it, on every write path (form, API).
     */
    protected static function booted(): void
    {
        static::saving(function (Account $account): void {
            if ($account->exists && $account->isDirty(['cash_plan_included', 'cash_plan_credit_line', 'currency_id'])) {
                $account->cash_band_min = null;
                $account->cash_band_max = null;
                // Write the nulls even if the band was empty when this model was loaded: another
                // request may have stored one since
                unset($account->original['cash_band_min'], $account->original['cash_band_max']);
            }
        });
    }

    /**
     * Whether the cash plan reviews a band and gives a verdict for this account. When false, the
     * account still takes part in the forecast and the allocation. The cash plan's consumers read
     * this, not the column, so a later account kind can change the rule here.
     */
    public function isCashPlanIncluded(): bool
    {
        return $this->cash_plan_included ?? true;
    }

    /**
     * Whether the band is a credit limit: [-limit, 0]. "Not included" wins over this flag.
     */
    public function isCashPlanCreditLine(): bool
    {
        return $this->isCashPlanIncluded() && ($this->cash_plan_credit_line ?? false);
    }

    public function config(): MorphOne
    {
        return $this->morphOne(AccountEntity::class, 'config');
    }

    public function accountGroup(): BelongsTo
    {
        return $this->belongsTo(AccountGroup::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function preferredFileImportProfile(): BelongsTo
    {
        return $this->belongsTo(FileImportProfile::class, 'preferred_file_import_profile_id');
    }

    public function resolveOpeningBalanceCurrency(): Currency
    {
        return $this->loadMissing('currency')->currency;
    }

    public function openingBalance(): object
    {
        return (object) [
            'id' => null,
            'date' => null,
            'transaction_type' => 'Opening balance',
            'transactionOperator' => 1,
            'config' => [
                'account_from_id' => null,
                'account_to_id' => null,
            ],
            'account_from_name' => null,
            'account_to_name' => null,
            'amount_from' => 0,
            'amount_to' => MoneyCast::toFloat($this->opening_balance),
            'tags' => [],
            'categories' => [],
            'reconciled' => 0,
            'comment' => null,
            'edit_url' => null,
            'delete_url' => null,
        ];
    }

    public function getAssociatedInvestmentsAndQuantity(?Carbon $untilDate = null): IlluminateCollection
    {
        return DB::table('transactions')
            ->select(
                'transaction_details_investment.investment_id',
                DB::raw("SUM( " .
                        TransactionTypeEnum::getQuantityMultiplierSqlCase("transactions.transaction_type") .
                        " * IFNULL(transaction_details_investment.quantity, 0)
                    ) AS quantity")
            )
            ->groupBy(
                'transaction_details_investment.investment_id',
            )
            ->leftJoin(
                'transaction_details_investment',
                'transactions.config_id',
                '=',
                'transaction_details_investment.id'
            )
            ->when(
                $untilDate,
                function ($query, $untilDate) {
                    $query->where('transactions.date', '<=', $untilDate);
                }
            )
            ->where('transactions.schedule', 0)
            ->where('transactions.config_type', 'investment')
            ->whereIn('transactions.transaction_type', TransactionTypeEnum::investmentTypesWithQuantityValues())
            ->where('transaction_details_investment.account_id', $this->config->id)
            ->get();
    }
}
