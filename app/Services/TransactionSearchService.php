<?php

namespace App\Services;

use App\Casts\MoneyCast;
use App\Http\Traits\CurrencyTrait;
use App\Models\Account;
use App\Models\Currency;
use App\Models\Transaction;
use App\Models\TransactionDetailStandard;
use App\Models\User;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Finds a user's recorded (not scheduled) transactions by the validated filters of FindTransactionsRequest.
 * Always call it in the request context of that user (CategoryService reads Auth).
 */
class TransactionSearchService
{
    use CurrencyTrait;

    private const int CHUNK_SIZE = 500;

    public function __construct(private readonly CategoryService $categoryService)
    {
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function count(User $user, array $filters): int
    {
        return $this->standardQuery($user, $filters)->count()
            + ($this->investmentQuery($user, $filters)?->count() ?? 0);
    }

    /**
     * All matching transactions with their relations and base-currency amounts, standard ones first.
     *
     * The ids are queried right away, but the transactions are only loaded in chunks while iterating: thousands
     * of them with their relations don't fit into PHP's default memory limit at once.
     *
     * @param array<string, mixed> $filters
     * @return Generator<int, Transaction>
     */
    public function find(User $user, array $filters): Generator
    {
        return $this->loadInChunks(
            $user,
            $this->standardQuery($user, $filters)->pluck('id'),
            $this->investmentQuery($user, $filters)?->pluck('id') ?? new Collection()
        );
    }

    /**
     * @param Collection<int, int> $standardIds
     * @param Collection<int, int> $investmentIds
     * @return Generator<int, Transaction>
     */
    private function loadInChunks(User $user, Collection $standardIds, Collection $investmentIds): Generator
    {
        $loaders = [
            [$standardIds, $this->loadStandard(...)],
            [$investmentIds, $this->loadInvestment(...)],
        ];

        // Read once: a cache refresh between two chunks must not mix rates within one search
        $baseCurrency = $this->getBaseCurrency($user->id);
        $allRatesMap = $this->allCurrencyRatesByMonth($user->id);

        foreach ($loaders as [$allIds, $load]) {
            foreach ($allIds->chunk(self::CHUNK_SIZE) as $ids) {
                $transactions = $load($ids);
                $this->addBaseCurrencyAmounts($transactions, $baseCurrency, $allRatesMap);

                // Keep the order of the search query
                $transactions = $transactions->keyBy('id');
                foreach ($ids as $id) {
                    if ($transactions->has($id)) {
                        yield $transactions->get($id);
                    }
                }
            }
        }
    }

    /**
     * @param Collection<int, int> $ids
     * @return EloquentCollection<int, Transaction>
     */
    private function loadStandard(Collection $ids): EloquentCollection
    {
        return Transaction::whereKey($ids)
            ->with([
                'config',
                'config.accountFrom',
                'config.accountTo',
                'currency',
                'transactionItems',
                'transactionItems.tags',
                'transactionItems.category',
                'transactionItems.category.parent',
            ])
            ->get()
            ->loadMorph('config.accountFrom', [Account::class => ['config', 'config.currency']])
            ->loadMorph('config.accountTo', [Account::class => ['config', 'config.currency']]);
    }

    /**
     * @param Collection<int, int> $ids
     * @return EloquentCollection<int, Transaction>
     */
    private function loadInvestment(Collection $ids): EloquentCollection
    {
        return Transaction::whereKey($ids)
            ->with([
                'config',
                'config.account',
                'config.account.config',
                'config.account.config.currency',
                'config.investment',
                'currency',
                'transactionSchedule',
            ])
            ->get();
    }

    /**
     * The filters shared by standard and investment transactions.
     *
     * @return Builder<Transaction>
     */
    private function baseQuery(User $user, array $filters, string $configType): Builder
    {
        return Transaction::where('user_id', $user->id)
            ->where('schedule', false)
            ->byType($configType)
            ->when($filters['date_from'] ?? null, fn ($query, $date) => $query->where('date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($query, $date) => $query->where('date', '<=', $date))
            ->when($filters['types'] ?? null, fn ($query, $types) => $query->whereIn('transaction_type', $types));
    }

    /**
     * @return Builder<Transaction>
     */
    private function standardQuery(User $user, array $filters): Builder
    {
        return $this->baseQuery($user, $filters, 'standard')
            ->when($filters['accounts'] ?? null, fn ($query, $ids) => $this->whereAccountOrPayee($query, $ids))
            ->when($filters['payees'] ?? null, fn ($query, $ids) => $this->whereAccountOrPayee($query, $ids))
            ->when($filters['categories'] ?? null, fn ($query, $ids) => $query->whereIn(
                'id',
                fn ($query) => $query->select('transaction_id')
                    ->from('transaction_items')
                    // Child categories are included for all parents
                    ->whereIn('category_id', $this->categoryService->getChildCategories($ids)->pluck('id'))
            ))
            ->when($filters['tags'] ?? null, fn ($query, $ids) => $query->whereIn(
                'id',
                fn ($query) => $query->select('transaction_id')
                    ->from('transaction_items')
                    ->whereIn(
                        'id',
                        fn ($query) => $query->select('transaction_item_id')
                            ->from('transaction_items_tags')
                            ->whereIn('tag_id', $ids)
                    )
            ))
            // Investments are an investment-only concept: a standard transaction can never match one
            ->when($filters['investments'] ?? null, fn ($query) => $query->whereRaw('1 = 0'));
    }

    /**
     * Null if a filter is present that only standard transactions can match.
     *
     * @return Builder<Transaction>|null
     */
    private function investmentQuery(User $user, array $filters): ?Builder
    {
        if (Arr::hasAny($filters, ['categories', 'payees', 'tags'])) {
            return null;
        }

        return $this->baseQuery($user, $filters, 'investment')
            ->when($filters['accounts'] ?? null, fn ($query, $ids) => $query->whereIn(
                'config_id',
                fn ($query) => $query->select('id')->from('transaction_details_investment')->whereIn('account_id', $ids)
            ))
            ->when($filters['investments'] ?? null, fn ($query, $ids) => $query->whereIn(
                'config_id',
                fn ($query) => $query->select('id')->from('transaction_details_investment')->whereIn('investment_id', $ids)
            ));
    }

    private function whereAccountOrPayee(Builder $query, array $accountEntityIds): Builder
    {
        return $query->whereIn(
            'config_id',
            fn ($query) => $query->select('id')
                ->from('transaction_details_standard')
                ->whereIn('account_from_id', $accountEntityIds)
                ->orWhereIn('account_to_id', $accountEntityIds)
        );
    }

    /**
     * Adds the monthly average rate to the base currency, and the amounts converted with it, to the
     * transactions, their config and their items.
     *
     * @param Collection<int, Transaction> $transactions
     * @param array<int, array<string, string>> $allRatesMap
     */
    private function addBaseCurrencyAmounts(Collection $transactions, Currency $baseCurrency, array $allRatesMap): void
    {
        foreach ($transactions as $transaction) {
            // Keep the exact decimal rate for Money arithmetic below; currencyRateToBase
            // itself stays a plain numeric API field, as it always has been.
            $exactRate = $this->getLatestRateFromMap(
                $transaction->currency_id,
                $transaction->date,
                $allRatesMap,
                $baseCurrency->id
            ) ?? '1';
            $transaction->currencyRateToBase = (float) $exactRate;

            $config = $transaction->config;
            if ($config instanceof TransactionDetailStandard) {
                if (! $config->amount_to->isZero()) {
                    $config->amount_to_base = $this->convertToBase($config->amount_to, $baseCurrency, $exactRate);
                }
                if (! $config->amount_from->isZero()) {
                    $config->amount_from_base = $this->convertToBase($config->amount_from, $baseCurrency, $exactRate);
                }
            }

            foreach ($transaction->transactionItems as $item) {
                $item->amount_in_base = $this->convertToBase($item->amount, $baseCurrency, $exactRate);
            }
        }
    }

    /**
     * Convert a Money amount into the user's base currency at the given rate, returning
     * a decimal string (matching the wire format of the cast-backed money fields this
     * value sits alongside in the response). Reuses the source amount's own scale for the
     * converted value, since no persisted column governs this transient, derived field.
     */
    private function convertToBase(Money $amount, Currency $baseCurrency, string $rate): string
    {
        $scale = $amount->getAmount()->getScale();
        $targetCurrency = MoneyCast::currencyFor($baseCurrency, $scale);

        return (string) $amount->convertedTo($targetCurrency, $rate, roundingMode: RoundingMode::HalfUp)->getAmount();
    }
}
