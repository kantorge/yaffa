<?php

namespace App\Services;

use App\Enums\TransactionType as TransactionTypeEnum;
use App\Http\Traits\CurrencyTrait;
use App\Jobs\CalculateAccountMonthlySummary;
use App\Models\AccountEntity;
use App\Models\Budget;
use App\Models\TransactionItem;
use App\Models\User;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class BudgetService
{
    use CurrencyTrait;

    public function __construct(private readonly RecurrenceRuleService $recurrenceRuleService)
    {
    }

    public function store(User $user, array $data): Budget
    {
        $budget = $user->budgets()->create($data);

        $this->recalculateAccountBalanceBudget($user, $budget->account_id);

        return $budget;
    }

    public function update(Budget $budget, array $data): Budget
    {
        $originalAccountId = $budget->account_id;

        $budget->fill($data);
        $budget->save();

        // The budget bucket a row feeds is keyed by its own account_id (FR-3); if that changed,
        // both the old account's (or the account-agnostic) bucket and the new one need recalculating.
        $this->recalculateAccountBalanceBudget($budget->user, $originalAccountId);
        if ($budget->account_id !== $originalAccountId) {
            $this->recalculateAccountBalanceBudget($budget->user, $budget->account_id);
        }

        return $budget;
    }

    /**
     * Replace a budget's recurrence going forward without rewriting its history: closes out the
     * source budget (its recurrence fields are overwritten with $data['original_schedule_config'],
     * which the frontend has already end_date-capped to the day before the new budget's
     * start_date) and creates $data as a brand new Budget row - mirroring how
     * TransactionApiController's 'replace' action closes a TransactionSchedule and creates a new
     * Transaction+TransactionSchedule, but simpler here since a Budget's recurrence fields live on
     * the row itself rather than a separate schedule model.
     */
    public function replace(User $user, array $data): Budget
    {
        return DB::transaction(function () use ($user, $data) {
            $sourceBudget = Budget::query()
                ->where('id', $data['id'])
                ->where('user_id', $user->id)
                ->firstOrFail();

            $originalAccountId = $sourceBudget->account_id;

            $sourceBudget->fill($data['original_schedule_config']);
            $sourceBudget->save();

            $newBudget = $this->store($user, $data);

            // store() above already recalculated the new budget's own account_id bucket, which
            // reflects the source budget's just-saved end_date too when both share an account -
            // only a *different* source account needs its own, separate recalculation.
            if ($originalAccountId !== $newBudget->account_id) {
                $this->recalculateAccountBalanceBudget($user, $originalAccountId);
            }

            return $newBudget;
        });
    }

    public function delete(Budget $budget): array
    {
        $success = false;
        $error = null;
        $user = $budget->user;
        $accountId = $budget->account_id;

        try {
            $success = (bool) $budget->delete();

            if ($success) {
                $this->recalculateAccountBalanceBudget($user, $accountId);
            } else {
                $error = __('Budget could not be deleted');
            }
        } catch (Throwable $e) {
            report($e);
            $error = __('Database error:') . ' ' . $e->getMessage();
        }

        return [
            'success' => $success,
            'error' => $error,
        ];
    }

    /**
     * Recalculate the account-balance budget bucket (FR-3) a Budget row with the given
     * account_id feeds - the account-specific bucket when set, the account-agnostic bucket
     * (account_entity_id = null) otherwise. Queued rather than dispatch_sync, matching the
     * existing forecast-bucket convention (TransactionService::recalculateSummaryStandard), since
     * the horizon runs out to the user's end_date rather than a single month.
     */
    private function recalculateAccountBalanceBudget(User $user, ?int $accountId): void
    {
        $accountEntity = $accountId ? AccountEntity::find($accountId) : null;

        CalculateAccountMonthlySummary::dispatchNamed($user, 'account_balance-budget', $accountEntity);
    }

    /**
     * Project the calendar dates on which this budget's period recurs within [$from, $to]
     * (inclusive of both ends) - $from is often the budget's own start_date, which must itself
     * be included as the first occurrence.
     *
     * @return Carbon[]
     */
    public function projectOccurrences(Budget $budget, Carbon $from, Carbon $to): array
    {
        // updated_at can be null for rows inserted outside Eloquent (e.g. the demo seed's raw
        // INSERT, which omits timestamp columns) - the null-safe access mirrors
        // Transaction::scheduleInstances()'s identical schedule-occurrence cache key.
        $cacheKey = "budget-occurrences:{$budget->id}:{$budget->updated_at?->timestamp}:"
            . "{$from->toDateString()}:{$to->toDateString()}";

        $dateStrings = Cache::remember($cacheKey, now()->addHour(), function () use ($budget, $from, $to) {
            $recurrence = $this->recurrenceRuleService->getRecurrenceBetween(
                $budget->start_date,
                $budget->effectiveRrule(),
                $from,
                $to,
            );

            return collect($recurrence)
                ->map(fn ($occurrence) => Carbon::instance($occurrence->getStart())->toDateString())
                ->values()
                ->all();
        });

        return collect($dateStrings)->map(fn ($date) => Carbon::parse($date))->values()->all();
    }

    /**
     * A budget's signed, inflation-adjusted amount per month in [$from, $to], in the budget's
     * currency. In the current month only the unspent part counts: max(0, |budget| - consumed),
     * with the budget's sign, so spending already recorded as fact is not counted twice.
     *
     * @param array<int, BigDecimal> $consumption currentMonthConsumption(), computed once per run
     * @return array<string, BigDecimal> keyed by 'Y-m-01'
     */
    public function monthlyAmounts(Budget $budget, Carbon $from, Carbon $to, array $consumption): array
    {
        $amounts = $this->projectedAmounts($budget, $from, $to);

        $month = Carbon::now()->format('Y-m-01');
        if (isset($amounts[$month])) {
            $remaining = $amounts[$month]->abs()->minus($consumption[$budget->id] ?? BigDecimal::zero());
            $amounts[$month] = $remaining->isPositive()
                ? $remaining->multipliedBy($budget->transaction_type->amountMultiplier())
                : BigDecimal::zero();
        }

        return $amounts;
    }

    /**
     * How much of each active budget this month's recorded standard transactions have used up,
     * as a non-negative amount in the budget's currency, by the remainder rule of the budget
     * check: bottom-up over the category tree, an actual on account X is matched at its category
     * by the rows for X first, then by the rows without an account; an actual no row matches
     * moves up to the parent. A matched actual stays, even beyond the row's amount.
     *
     * @return array<int, BigDecimal> keyed by budget id
     */
    public function currentMonthConsumption(User $user): array
    {
        $monthStart = Carbon::now()->startOfMonth();
        $monthEnd = Carbon::now()->endOfMonth();

        // Rows with an account first, then by start date and id (spec rule 4)
        $rowsByCategory = Budget::query()
            ->where('user_id', $user->id)
            ->where('active', true)
            ->get()
            ->sortBy([
                fn (Budget $a, Budget $b) => ($a->account_id === null) <=> ($b->account_id === null),
                fn (Budget $a, Budget $b) => $a->start_date <=> $b->start_date,
                fn (Budget $a, Budget $b) => $a->id <=> $b->id,
            ])
            ->groupBy('category_id');

        if ($rowsByCategory->isEmpty()) {
            return [];
        }

        // [category][account] => signed amount in the account's currency; withdrawals negative
        $pools = [];
        $currencies = [];
        foreach ($this->actuals($user, $monthStart, $monthEnd) as $row) {
            $amount = BigDecimal::of($row->total);
            if ($row->transaction_type === TransactionTypeEnum::WITHDRAWAL->value) {
                $amount = $amount->negated();
            }
            $pools[$row->category_id][$row->account_id] = ($pools[$row->category_id][$row->account_id] ?? BigDecimal::zero())->plus($amount);
            $currencies[$row->account_id] = $row->currency_id;
        }

        if ($pools === []) {
            return [];
        }

        // Actuals of an account in another currency are converted for rows without an account
        // (base currency) at the current month's rate, as the cash flow report converts it.
        $baseCurrencyId = $this->getBaseCurrency($user->id)?->id;
        $ratesMap = $baseCurrencyId !== null ? $this->allCurrencyRatesByMonth($user->id) : [];
        $toBase = fn (int $accountId): string => $baseCurrencyId === null
            ? '1'
            : ($this->getLatestRateFromMap($currencies[$accountId] ?? null, $monthStart, $ratesMap, $baseCurrencyId) ?? '1');

        $parents = $user->categories()->pluck('parent_id', 'id')->all();
        $consumed = [];

        $this->settleBottomUp($pools, $parents, $rowsByCategory, function (int $categoryId, Collection $rows, array $pool) use (&$consumed, $toBase, $monthStart, $monthEnd): void {
            foreach ($rows->whereNotNull('account_id') as $budget) {
                if (isset($pool[$budget->account_id])) {
                    $consumed[$budget->id] = $this->consume($pool[$budget->account_id], $budget, $monthStart, $monthEnd);
                }
            }

            $nullRows = $rows->whereNull('account_id');
            if ($nullRows->isEmpty()) {
                return;
            }

            $basePool = [];
            foreach ($pool as $accountId => $amount) {
                $basePool[$accountId] = $amount->multipliedBy($toBase($accountId));
            }
            ksort($basePool);

            foreach ($nullRows as $budget) {
                $capacity = $this->currentMonthCapacity($budget, $monthStart, $monthEnd);
                $taken = BigDecimal::zero();
                foreach ($basePool as $accountId => $amount) {
                    $taken = $taken->plus($this->take($basePool[$accountId], $budget, $capacity->minus($taken)));
                }
                $consumed[$budget->id] = $taken;
            }
        });

        return $consumed;
    }

    /**
     * The actuals each budget without an account covers under the remainder rule, over
     * [$from, $to]: absolute amounts (withdrawals and deposits) per account, converted to the base
     * currency with the rate of their month. Only the given accounts count. Used by the cash plan
     * to split a budget without an account across accounts by historical share.
     *
     * @param int[] $accountIds
     * @return array<int, array<int, BigDecimal>> category id => account id => amount
     */
    public function coveredActuals(User $user, Carbon $from, Carbon $to, array $accountIds): array
    {
        $rowsByCategory = Budget::query()
            ->where('user_id', $user->id)
            ->where('active', true)
            ->get(['id', 'category_id', 'account_id'])
            ->groupBy('category_id');
        $baseCurrencyId = $this->getBaseCurrency($user->id)?->id;
        if ($rowsByCategory->isEmpty() || $baseCurrencyId === null) {
            return [];
        }

        $ratesMap = $this->allCurrencyRatesByMonth($user->id);
        // The account's currency, not the transaction's stored one
        $currencies = AccountEntity::query()->accounts()->whereKey($accountIds)
            ->join('accounts', 'accounts.id', '=', 'account_entities.config_id')
            ->pluck('accounts.currency_id', 'account_entities.id')
            ->all();
        $pools = [];
        foreach ($this->actuals($user, $from, $to) as $row) {
            if (!isset($currencies[$row->account_id])) {
                continue;
            }
            $rate = $this->getLatestRateFromMap($currencies[$row->account_id], Carbon::parse($row->month), $ratesMap, $baseCurrencyId) ?? '1';
            $pools[$row->category_id][$row->account_id] = ($pools[$row->category_id][$row->account_id] ?? BigDecimal::zero())
                ->plus(BigDecimal::of($row->total)->multipliedBy($rate));
        }

        $covered = [];
        $this->settleBottomUp($pools, $user->categories()->pluck('parent_id', 'id')->all(), $rowsByCategory, function (int $categoryId, Collection $rows, array $pool) use (&$covered): void {
            if ($rows->whereNull('account_id')->isNotEmpty()) {
                $covered[$categoryId] = $pool;
            }
        });

        return $covered;
    }

    /**
     * The remainder rule's walk over the category tree, deepest first. At each category with
     * actuals, $settle receives the category's budget rows and its pool (account id => amount).
     * Then an account's actuals stay if a row of the category is for that account or has no
     * account; the rest move up to the parent. Actuals that reach the root unmatched are dropped.
     *
     * @param array<int, array<int, BigDecimal>> $pools category id => account id => amount
     * @param array<int, int|null> $parents id => parent_id
     * @param Collection<int|string, \Illuminate\Database\Eloquent\Collection<int, Budget>> $rowsByCategory
     * @param Closure(int, Collection<int, Budget>, array<int, BigDecimal>): void $settle
     */
    private function settleBottomUp(array $pools, array $parents, Collection $rowsByCategory, Closure $settle): void
    {
        foreach ($this->bottomUp($parents) as $categoryId) {
            if (empty($pools[$categoryId])) {
                continue;
            }

            $rows = $rowsByCategory->get($categoryId, collect());
            $settle($categoryId, $rows, $pools[$categoryId]);

            // A row without an account matches every account: nothing moves up
            $parentId = $parents[$categoryId] ?? null;
            if ($rows->whereNull('account_id')->isNotEmpty() || $parentId === null || !array_key_exists($parentId, $parents)) {
                continue;
            }

            $matchedAccounts = $rows->pluck('account_id')->flip();
            foreach ($pools[$categoryId] as $accountId => $amount) {
                if (!$matchedAccounts->has($accountId)) {
                    $pools[$parentId][$accountId] = ($pools[$parentId][$accountId] ?? BigDecimal::zero())->plus($amount);
                }
            }
        }
    }

    /**
     * Signed, inflation-adjusted amount per occurrence month, before the current-month remainder.
     *
     * @return array<string, BigDecimal>
     */
    private function projectedAmounts(Budget $budget, Carbon $from, Carbon $to): array
    {
        $inflationCalculator = new InflationCalculator();
        // Raw decimal: the Money cast would resolve the budget's currency just to read the amount
        $amount = BigDecimal::of($budget->getRawOriginal('amount'))
            ->multipliedBy($budget->transaction_type->amountMultiplier());

        $amounts = [];
        foreach ($this->projectOccurrences($budget, $from, $to) as $occurrenceDate) {
            $month = $occurrenceDate->format('Y-m-01');
            // Cast to string: BigDecimal::multipliedBy() deprecates a raw float operand
            $multiplier = (string) $inflationCalculator->applyAnnualRate(1.0, $budget->inflation, $budget->start_date, $occurrenceDate);
            $amounts[$month] = ($amounts[$month] ?? BigDecimal::zero())->plus($amount->multipliedBy($multiplier));
        }

        return $amounts;
    }

    private function currentMonthCapacity(Budget $budget, Carbon $monthStart, Carbon $monthEnd): BigDecimal
    {
        return ($this->projectedAmounts($budget, $monthStart, $monthEnd)[$monthStart->format('Y-m-01')] ?? BigDecimal::zero())->abs();
    }

    private function consume(BigDecimal &$pool, Budget $budget, Carbon $monthStart, Carbon $monthEnd): BigDecimal
    {
        return $this->take($pool, $budget, $this->currentMonthCapacity($budget, $monthStart, $monthEnd));
    }

    /**
     * Take up to $capacity from a signed pool in the budget's direction (a withdrawal budget
     * takes spending, a deposit budget takes income), reducing the pool by what was taken.
     */
    private function take(BigDecimal &$pool, Budget $budget, BigDecimal $capacity): BigDecimal
    {
        $sign = $budget->transaction_type->amountMultiplier();
        $available = $pool->multipliedBy($sign);
        if (!$available->isPositive() || !$capacity->isPositive()) {
            return BigDecimal::zero();
        }

        $taken = $available->isLessThan($capacity) ? $available : $capacity;
        $pool = $pool->minus($taken->multipliedBy($sign));

        return $taken;
    }

    /**
     * Recorded withdrawals and deposits in [$from, $to], summed per month, category, account and
     * direction, in the transaction's currency (the account's currency).
     */
    private function actuals(User $user, Carbon $from, Carbon $to): Collection
    {
        $withdrawal = TransactionTypeEnum::WITHDRAWAL->value;

        return TransactionItem::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->join('transaction_details_standard', 'transaction_details_standard.id', '=', 'transactions.config_id')
            ->where('transactions.user_id', $user->id)
            ->where('transactions.schedule', false)
            ->where('transactions.config_type', 'standard')
            ->whereIn('transactions.transaction_type', [$withdrawal, TransactionTypeEnum::DEPOSIT->value])
            ->whereBetween('transactions.date', [$from->toDateString(), $to->toDateString()])
            ->whereNotNull('transaction_items.category_id')
            ->selectRaw(
                "DATE_FORMAT(transactions.date, '%Y-%m-01') AS month, "
                . 'transaction_items.category_id, transactions.transaction_type, transactions.currency_id, '
                . 'CASE WHEN transactions.transaction_type = ? THEN transaction_details_standard.account_from_id '
                . 'ELSE transaction_details_standard.account_to_id END AS account_id, '
                . 'SUM(transaction_items.amount) AS total',
                [$withdrawal]
            )
            ->groupBy('month', 'transaction_items.category_id', 'transactions.transaction_type', 'transactions.currency_id', 'account_id')
            ->toBase()
            ->get();
    }

    /**
     * Category ids, deepest first, so a child is settled before its parent.
     *
     * @param array<int, int|null> $parents id => parent_id
     * @return int[]
     */
    private function bottomUp(array $parents): array
    {
        $depth = function (int $id) use ($parents): int {
            $depth = 0;
            $seen = [];
            while (($parent = $parents[$id] ?? null) !== null && !isset($seen[$parent])) {
                $seen[$parent] = true;
                $id = $parent;
                $depth++;
            }

            return $depth;
        };

        $ids = array_keys($parents);
        usort($ids, fn (int $a, int $b) => $depth($b) <=> $depth($a));

        return $ids;
    }
}
