<?php

namespace App\Jobs;

use App\Enums\TransactionType as TransactionTypeEnum;
use App\Http\Traits\ScheduleTrait;
use App\Models\Account;
use App\Models\AccountEntity;
use App\Models\AccountMonthlySummary;
use App\Models\Budget;
use App\Models\Investment;
use App\Models\Transaction;
use App\Models\TransactionDetailInvestment;
use App\Models\TransactionDetailStandard;
use App\Models\User;
use App\Services\BudgetService;
use App\Services\InvestmentService;
use App\Support\ScheduleInstance;
use Brick\Math\BigDecimal;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Closure;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

#[Timeout(240)]
class CalculateAccountMonthlySummary implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use ScheduleTrait;
    use SerializesModels;

    private User $user;
    private ?AccountEntity $accountEntity;
    private string $task;
    private ?Carbon $dateFrom;
    private ?Carbon $dateTo;
    private InvestmentService $investmentService;
    private BudgetService $budgetService;

    /**
     * Create a new job instance.
     */
    public function __construct(
        User $user,
        string $task,
        ?AccountEntity $accountEntity = null,
        ?Carbon $dateFrom = null,
        ?Carbon $dateTo = null
    ) {
        // The user is always required, but used only for the budget task, where no account is provided
        $this->user = $user;
        $this->accountEntity = $accountEntity?->load('config');
        $this->task = $task;
        $this->dateFrom = $dateFrom;
        $this->dateTo = $dateTo;
    }

    /**
     * The job_batches.name this task would be dispatched under, matching the pattern
     * CalculateAccountMonthlySummaries::dispatchBatch() already builds
     * ('CalculateAccountMonthlySummariesJob-{task}-{userId}'). The sole source of truth for this
     * format, so readers (AccountMonthlySummary::isCalculationInProgress()) and every dispatch
     * site name their batches identically instead of hand-building the string per call site.
     */
    public static function batchName(int $userId, string $task): string
    {
        return 'CalculateAccountMonthlySummariesJob-' . $task . '-' . $userId;
    }

    /**
     * The lock that serializes runs for one bucket of summary rows (user, task, account).
     */
    public static function lockKey(int $userId, string $task, ?int $accountEntityId): string
    {
        return "account-monthly-summary:{$userId}:{$task}:" . ($accountEntityId ?? 'none');
    }

    /**
     * Dispatch a single instance of this job as its own named batch, so it shows up in
     * AccountMonthlySummary::isCalculationInProgress() the same way the full recalculation
     * command's batches do. Unlike CalculateAccountMonthlySummaries::dispatchBatch(), this does
     * NOT cancel same-named predecessors - these incremental dispatches (one per edited
     * transaction/budget) target one account at a time and may legitimately run concurrently with
     * an unrelated account's still-in-flight job of the same task.
     */
    public static function dispatchNamed(
        User $user,
        string $task,
        ?AccountEntity $accountEntity = null,
        ?Carbon $dateFrom = null,
        ?Carbon $dateTo = null
    ): void {
        Bus::batch([new self($user, $task, $accountEntity, $dateFrom, $dateTo)])
            ->name(self::batchName($user->id, $task))
            ->dispatch();
    }

    /**
     * Execute the job.
     */
    public function handle(InvestmentService $investmentService, BudgetService $budgetService): void
    {
        // Batch cancellation only marks the batch; a job already on the queue still gets
        // dequeued and must check this itself before touching the DB (see
        // AccountEntityApiController::recalculateAccountMonthlySummaries).
        if ($this->batch()?->cancelled()) {
            return;
        }

        $this->investmentService = $investmentService;
        $this->budgetService = $budgetService;

        // Every task calculates its bucket's rows, then replaces the stored ones: two workers on the same
        // bucket could both insert, or the one with older data could finish last. Taken here rather than with the
        // WithoutOverlapping middleware, which would silently drop a dispatch_sync() run.
        Cache::lock(self::lockKey($this->user->id, $this->task, $this->accountEntity?->id), 240)
            ->block(60, fn () => $this->runTask());
    }

    private function runTask(): void
    {
        switch ($this->task) {
            case 'account_balance-fact':
                $this->handleAccountBalanceFact();
                break;
            case 'account_balance-forecast':
                $this->handleAccountBalanceForecast();
                break;
            case 'investment_value-fact':
                $this->handleInvestmentValueFact();
                break;
            case 'investment_value-forecast':
                $this->handleInvestmentValueForecast();
                break;
            case 'account_balance-budget':
                $this->handleAccountBalanceBudget();
                break;
            default:
                // At the moment, we don't expect any other tasks
                break;
        }
    }

    private function handleAccountBalanceFact(): void
    {
        // The opening balance row (the fact row without a flow) must stay right before the first month.
        // Rebuild in full if a partial range reaches it, as that would delete it or add rows before it,
        // or if the first transaction is now in another month, as that moves it.
        if ($this->dateFrom !== null && AccountMonthlySummary::where('account_entity_id', $this->accountEntity->id)
            ->where('transaction_type', 'account_balance')
            ->where('data_type', 'fact')
            ->whereNull('flow')
            ->where(fn ($query) => $query
                ->where('date', '>=', $this->dateFrom)
                ->orWhere('date', '!=', $this->openingBalanceDate()->toDateString()))
            ->exists()
        ) {
            $this->dateFrom = null;
            $this->dateTo = null;
        }

        $stale = AccountMonthlySummary::where('account_entity_id', $this->accountEntity->id)
            ->where('transaction_type', 'account_balance')
            ->where('data_type', 'fact')
            // Optionally, only delete data between the given dates
            ->when(
                $this->dateFrom,
                fn ($query) => $query->where('date', '>=', $this->dateFrom)
            )
            ->when(
                $this->dateTo,
                fn ($query) => $query->where('date', '<=', $this->dateTo)
            );

        $this->replaceRows($stale, $this->getAccountBalanceFactData());
    }

    private function handleAccountBalanceForecast(): void
    {
        $stale = AccountMonthlySummary::where('account_entity_id', $this->accountEntity->id)
            ->where('transaction_type', 'account_balance')
            ->where('data_type', 'forecast');

        $this->replaceRows($stale, $this->getAccountBalanceForecastData());
    }

    private function handleInvestmentValueFact(): void
    {
        $stale = AccountMonthlySummary::where('account_entity_id', $this->accountEntity->id)
            ->where('transaction_type', 'investment_value')
            ->where('data_type', 'fact')
            // Optionally, only from the first affected month: the value is cumulative, so there is no end date
            ->when(
                $this->dateFrom,
                fn ($query) => $query->where('date', '>=', $this->dateFrom)
            );

        $this->replaceRows($stale, $this->getInvestmentValueFactData());
    }

    private function handleInvestmentValueForecast(): void
    {
        $stale = AccountMonthlySummary::where('account_entity_id', $this->accountEntity->id)
            ->where('transaction_type', 'investment_value')
            ->where('data_type', 'forecast');

        $this->replaceRows($stale, $this->getInvestmentValueForecastData());
    }

    private function handleAccountBalanceBudget(): void
    {
        $stale = AccountMonthlySummary::when(
            $this->accountEntity,
            fn ($query) => $query->where('account_entity_id', $this->accountEntity->id),
            fn ($query) => $query->whereNull('account_entity_id')
        )
            ->where('user_id', $this->user->id)
            ->where('transaction_type', 'account_balance')
            ->where('data_type', 'budget');

        $this->replaceRows($stale, $this->getAccountBalanceBudgetData());
    }

    /**
     * Swap a bucket's rows in one transaction, so an interrupted run keeps the previous rows. The new
     * rows are calculated before it starts: deleting first would hold the locks for the whole
     * calculation. Retried, as workers on neighbouring buckets can deadlock on the index gaps.
     *
     * @param Builder<AccountMonthlySummary> $stale
     */
    private function replaceRows(Builder $stale, Collection $rows): void
    {
        DB::transaction(function () use ($stale, $rows): void {
            $stale->delete();
            AccountMonthlySummary::insert($rows->toArray());
        }, 5);
    }

    /**
     * Get the monthly summary data for standard transactions for the account (accountEntity) provided at class level.
     * The function loops through all months between the first and last transaction associated with the account.
     * and also prepends the opening balance as the first available month.
     *
     * When dateFrom and dateTo are both provided (partial recalculation), only data within that range is generated
     * and the opening balance is not added again (it was already stored during a previous full recalculation).
     */
    private function getAccountBalanceFactData(): Collection
    {
        // Get the dates of the first and last transaction for this account.
        // When dateTo is set, the period is capped at that date to avoid regenerating and duplicating
        // records for months that are outside the targeted recalculation range.
        // Cloned, as startOfMonth()/endOfMonth() below would move the bounds of the rows to replace
        $firstTransactionDate = $this->dateFrom?->clone() ??
            Carbon::parse($this->accountEntity->allTransactionDates()->min('date'));
        $lastTransactionDate = $this->dateTo?->clone() ??
            Carbon::parse($this->accountEntity->allTransactionDates()->max('date'));

        // Loop through all months between the first and last transaction, using the first day of the month
        $period = CarbonPeriod::between(
            $firstTransactionDate->startOfMonth(),
            $lastTransactionDate->endOfMonth()
        )
            ->months();

        $results = new Collection();

        foreach ($period as $month) {
            // Create a Carbon instance of the month
            $carbonMonth = Carbon::instance($month);

            // One row per flow (income, expense, transfer, investment); their sum is the month's
            // recorded net change, so readers that sum every row are unaffected.
            $amounts = AccountMonthlySummary::calculateAccountBalanceFactByFlow(
                $this->accountEntity,
                $carbonMonth
            );

            foreach ($amounts as $flow => $amount) {
                // Don't store zero values
                if ($amount->isZero()) {
                    continue;
                }

                // Push new data to the results collection, which represents an AccountMonthlySummary model
                $results->push([
                    'date' => $carbonMonth,
                    'user_id' => $this->accountEntity->user_id,
                    'account_entity_id' => $this->accountEntity->id,
                    'transaction_type' => 'account_balance',
                    'data_type' => 'fact',
                    'flow' => $flow,
                    'amount' => (string) $amount,
                ]);
            }
        }

        // Only add the opening balance for a full (non-partial) recalculation.
        // When dateFrom is set (partial recalculation), the opening balance already exists from a prior
        // full recalculation and must not be inserted again to avoid duplicating it.
        if ($this->dateFrom === null) {
            $results->prepend([
                'date' => $this->openingBalanceDate(),
                'user_id' => $this->accountEntity->user_id,
                'account_entity_id' => $this->accountEntity->id,
                'transaction_type' => 'account_balance',
                'data_type' => 'fact',
                'flow' => null,
                'amount' => $this->accountEntity->config instanceof Account
                    ? (string) $this->accountEntity->config->opening_balance->getAmount()
                    : '0',
            ]);
        }

        return $results;
    }

    /**
     * The month before the first transaction. Always before the current month, also without past
     * transactions: the opening balance is money the account already holds, not a change of this
     * month or a later one.
     */
    private function openingBalanceDate(): Carbon
    {
        return Carbon::parse($this->accountEntity->allTransactionDates()->min('date'))
            ->startOfMonth()
            ->min(Carbon::now()->startOfMonth())
            ->subMonth();
    }

    private function getAccountBalanceForecastData(): Collection
    {
        // Get all active scheduled standard transactions for this account
        $scheduledStandardTransactions = Transaction::with([
            'config',
            'transactionSchedule',
        ])
            ->byType('standard')
            ->isSchedule()
            ->whereHas(
                'transactionSchedule',
                fn ($query) => $query->where('active', true)
            )
            ->whereHasMorph(
                'config',
                TransactionDetailStandard::class,
                fn ($query) => $query
                    ->where('account_from_id', $this->accountEntity->id)
                    ->orWhere('account_to_id', $this->accountEntity->id)
            )
            ->get();

        // Get all active scheduled investment transactions for this account
        $scheduledInvestmentTransactions = Transaction::with([
            'config',
            'transactionSchedule',
        ])
            ->byType('investment')
            ->isSchedule()
            ->whereHas(
                'transactionSchedule',
                fn ($query) => $query->where('active', true)
            )
            ->whereHasMorph(
                'config',
                TransactionDetailInvestment::class,
                fn ($query) => $query->where('account_id', $this->accountEntity->id)
            )
            ->get();

        // If no scheduled transactions were found, we can return an empty collection
        if ($scheduledStandardTransactions->isEmpty() && $scheduledInvestmentTransactions->isEmpty()) {
            return new Collection();
        }

        // Get all instances of the transactions, added to new collections of transactions
        $scheduledStandardTransactionInstances = $this->getScheduleInstances(
            $scheduledStandardTransactions,
            'next'
        );
        $scheduledInvestmentTransactionInstances = $this->getScheduleInstances(
            $scheduledInvestmentTransactions,
            'next'
        );

        // Convert the transaction dates to 'Y-m-01' format and group by the formatted date
        $scheduledStandardTransactionInstances = $scheduledStandardTransactionInstances
            ->groupBy(fn ($transaction) => Carbon::parse($transaction->date)->format('Y-m-01'));
        $scheduledInvestmentTransactionInstances = $scheduledInvestmentTransactionInstances
            ->groupBy(fn ($transaction) => Carbon::parse($transaction->date)->format('Y-m-01'));

        // Collect the list of months from both types of transactions, and create a unique list, sorted
        $monthsToLoop = collect(array_merge(
            $scheduledStandardTransactionInstances->keys()->toArray(),
            $scheduledInvestmentTransactionInstances->keys()->toArray()
        ))
            ->unique()
            ->sort();

        $results = new Collection();

        // Loop through the grouped standard transactions
        foreach ($monthsToLoop as $month) {
            // Get the investment transactions for the same month
            $investmentTransactions = $scheduledInvestmentTransactionInstances[$month] ?? collect();

            // Split the transactions into from and to transactions
            [$transactionsFrom, $transactionsTo] = ($scheduledStandardTransactionInstances[$month] ?? collect())->partition(
                fn (ScheduleInstance $transaction) =>
                    $transaction->config instanceof TransactionDetailStandard
                    && $transaction->config->account_from_id === $this->accountEntity->id
            );

            // FR-8: each instance carries its own inflation-compounded multiplier (computed once,
            // in Transaction::scheduleInstances(), from the schedule's own inflation rate).
            // Summed exactly via sumBigDecimal: multiplying a Money's BigDecimal amount by the
            // multiplier here already drops the Money wrapper down to a plain BigDecimal.
            $sumFrom = fn (Collection $transactions) => $this->sumBigDecimal(
                $transactions,
                fn (ScheduleInstance $transaction) => $transaction->config?->amount_from
                    ?->getAmount()->multipliedBy($transaction->inflationMultiplier)
            );
            $sumTo = fn (Collection $transactions) => $this->sumBigDecimal(
                $transactions,
                fn (ScheduleInstance $transaction) => $transaction->config?->amount_to
                    ?->getAmount()->multipliedBy($transaction->inflationMultiplier)
            );
            $isTransfer = fn (ScheduleInstance $transaction) => $transaction->transaction_type === TransactionTypeEnum::TRANSFER;

            // One row per flow (cash plan, shared layer B). Their sum is the previous single net row,
            // so readers that sum every row (the cash flow report) see the same numbers.
            $amountsByFlow = [
                'income' => $sumTo($transactionsTo->reject($isTransfer)),
                'expense' => $sumFrom($transactionsFrom->reject($isTransfer))->negated(),
                'transfer' => $sumTo($transactionsTo->filter($isTransfer))->minus($sumFrom($transactionsFrom->filter($isTransfer))),
                'investment' => $this->sumBigDecimal(
                    $investmentTransactions,
                    fn (ScheduleInstance $transaction) => $transaction->cashflow_value
                        ?->getAmount()->multipliedBy($transaction->inflationMultiplier)
                ),
            ];

            foreach ($amountsByFlow as $flow => $amount) {
                // Don't store zero values
                if ($amount->isZero()) {
                    continue;
                }

                $results->push([
                    'date' => Carbon::createFromFormat('Y-m-d', $month),
                    'user_id' => $this->accountEntity->user_id,
                    'account_entity_id' => $this->accountEntity->id,
                    'transaction_type' => 'account_balance',
                    'data_type' => 'forecast',
                    'flow' => $flow,
                    'amount' => (string) $amount,
                ]);
            }
        }
        return $results;
    }

    /**
     * Sum a BigDecimal-returning extractor across a collection exactly, skipping null
     * results (e.g. no price found for an investment/date pair), instead of via
     * Collection::sum() (which does native `+=` and can't handle Money/BigDecimal values at
     * all, let alone exactly).
     *
     * @param  iterable<int|string, mixed>  $items
     * @param  Closure(mixed, int|string): ?BigDecimal  $extractor
     */
    private function sumBigDecimal(iterable $items, Closure $extractor): BigDecimal
    {
        $sum = BigDecimal::zero();

        foreach ($items as $key => $item) {
            $value = $extractor($item, $key);

            if ($value === null) {
                continue;
            }

            $sum = $sum->plus($value);
        }

        return $sum;
    }

    /**
     * Get the monthly summary data for investment transactions for the account (accountEntity) provided at class level.
     * The function loops through all months between the first and last transaction.
     */
    private function getInvestmentValueFactData(): Collection
    {
        // Return an empty collection if the account has no investment transactions associated
        if ($this->accountEntity->transactionsInvestment()->count() === 0) {
            return new Collection();
        }

        // Get the date of the first last transaction for this account. The last date is the end of this month.
        // The dates need to be taken only for investment transactions,
        // as the investment value is not dependent on standard transactions.
        $firstTransactionDate = Carbon::parse($this->accountEntity->transactionsInvestment()->min('date'));
        if ($this->dateFrom !== null) {
            $firstTransactionDate = $firstTransactionDate->max($this->dateFrom)->clone();
        }
        $lastTransactionDate = Carbon::now()->endOfMonth();

        // Loop through all months between the first and last transaction, using the first day of the month
        $months = collect($firstTransactionDate->startOfMonth()->monthsUntil($lastTransactionDate))
            ->map(fn ($month) => Carbon::instance($month));

        // Batch-fetch every investment price this run could need, once, up front - the same
        // getLatestPricesBatchExact() precedent getInvestmentValueForecastData() already
        // established - instead of one Investment::find() + price lookup per investment per month.
        $investmentIds = TransactionDetailInvestment::query()
            ->where('account_id', $this->accountEntity->id)
            ->distinct()
            ->pluck('investment_id');
        $investments = Investment::whereIn('id', $investmentIds)->with('currency')->get();

        $priceRequests = new Collection();
        foreach ($months as $month) {
            $endOfMonth = $month->clone()->endOfMonth();
            foreach ($investments as $investment) {
                $priceRequests->push(['investment' => $investment, 'date' => $endOfMonth]);
            }
        }
        $priceMap = $this->investmentService->getLatestPricesBatchExact($priceRequests);

        $results = new Collection();

        foreach ($months as $carbonMonth) {
            $amount = AccountMonthlySummary::calculateInvestmentValueFact(
                $this->accountEntity,
                $carbonMonth,
                $priceMap
            );

            // Here we intentionally store zero values, as it's valid to have a zero value for a month
            // and we don't want to get stuck with a previous non-zero value

            $results->push([
                'date' => $carbonMonth,
                'user_id' => $this->accountEntity->user_id,
                'account_entity_id' => $this->accountEntity->id,
                'transaction_type' => 'investment_value',
                'data_type' => 'fact',
                'amount' => (string) $amount,
            ]);
        }

        return $results;
    }

    /**
     * Get the monthly summary data for investment transactions for the account (accountEntity) provided at class level.
     *
     * This is a relatively complex calculation, as every month's value is calculated based on the previous month.
     * In this case, it involves both previous fact values, and forecast values.
     * The price is still taken from known fact values, but the quantity is calculated based on the forecast values, too
     */
    private function getInvestmentValueForecastData(): Collection
    {
        // Get all active scheduled investment transactions for this account
        $scheduledTransactions = Transaction::with([
            'config',
            'transactionSchedule',
        ])
            ->byType('investment')
            ->isSchedule()
            ->whereHas(
                'transactionSchedule',
                fn ($query) => $query->where('active', true)
            )
            ->whereHasMorph(
                'config',
                TransactionDetailInvestment::class,
                fn ($query) => $query->where('account_id', $this->accountEntity->id)
            )
            // Filter items where the transaction type has a quantity operator
            ->whereIn('transaction_type', TransactionTypeEnum::investmentTypesWithQuantityValues())
            ->get();

        // Get all fact transactions for this account, as it is used as a baseline for the forecast
        $factTransactions = Transaction::with([
            'config',
            'transactionSchedule',
        ])
            ->byType('investment')
            ->where('schedule', false)
            ->whereHasMorph(
                'config',
                TransactionDetailInvestment::class,
                fn ($query) => $query->where('account_id', $this->accountEntity->id)
            )
            // Filter items where the transaction type has a quantity operator
            ->whereIn('transaction_type', TransactionTypeEnum::investmentTypesWithQuantityValues())
            ->get();

        // Get all instances of the schedules, added to a new transactions collection
        $scheduledTransactionInstances = $this->getScheduleInstances($scheduledTransactions, 'next');

        $allTransactionsInstances = $factTransactions->concat($scheduledTransactionInstances);

        // If no investment transactions are found at all, we can return an empty collection
        if ($allTransactionsInstances->isEmpty()) {
            return new Collection();
        }

        // The first date to calculate the forecast is the next month after now
        $firstForecastDate = Carbon::now()->addMonthNoOverflow();

        // We need to forecast until the user's end date
        $lastForecastDate = $this->user->end_date;

        $months = collect($firstForecastDate->startOfMonth()->monthsUntil($lastForecastDate))
            ->map(fn ($month) => Carbon::instance($month)->endOfMonth());

        // Batch-fetch every investment price this run could need, once, up front, instead of
        // one Investment::find() + price lookup per investment per forecast month (FR-9) - this
        // was the dominant cost in a 16-19s job per forecast-performance.md's profiling.
        $investmentIds = $allTransactionsInstances->pluck('config.investment_id')->filter()->unique()->values();
        // Eager-load currency so InvestmentPrice/TransactionDetailInvestment's price-currency
        // resolution (MoneyCast) can reuse these already-loaded Investment instances below,
        // instead of lazy-loading investment.currency per price/transaction row.
        $investments = Investment::whereIn('id', $investmentIds)->with('currency')->get();

        $priceRequests = new Collection();
        foreach ($months as $carbonEndOfMonth) {
            foreach ($investments as $investment) {
                $priceRequests->push(['investment' => $investment, 'date' => $carbonEndOfMonth]);
            }
        }
        // Exact BigDecimal map (not the float-collapsing getLatestPricesBatch()) - this feeds
        // an accumulation below, not a display, so precision must survive past this lookup.
        $priceMap = $this->investmentService->getLatestPricesBatchExact($priceRequests);

        $results = new Collection();
        $currentTransactionCount = 0;
        $quantities = collect();

        foreach ($months as $carbonEndOfMonth) {
            // This loop reproduces the functionality of the calculateInvestmentValueFact method,
            // and that of the getAssociatedInvestmentsAndQuantity method in the Account model,
            // using the already loaded transactions.

            // First, we need to get all the transactions up to the given month
            $transactions = $allTransactionsInstances->where('date', '<=', $carbonEndOfMonth);

            // The quantity does not need to be calculated, if there are no new transactions
            if ($transactions->count() > $currentTransactionCount || $currentTransactionCount === 0) {
                // Then, we need to group the transactions by investment_id of the config
                $groupedTransactions = $transactions->groupBy('config.investment_id');

                // For all groups, let's calculate the cummulated quantity up to the end of the month.
                // $transaction->config->quantity is already a BigDecimal (DecimalCast) - no
                // need to unwrap it, since this feeds an accumulation, not a display.
                $quantities = $groupedTransactions->map(
                    fn ($group) => $this->sumBigDecimal(
                        $group,
                        fn ($transaction) => $transaction->config?->quantity
                            ?->multipliedBy($transaction->transaction_type->quantityMultiplier())
                    )
                );
            }

            $amount = $this->sumBigDecimal(
                $quantities,
                function (BigDecimal $quantity, $investmentId) use ($carbonEndOfMonth, $priceMap) {
                    // Get the latest known price up to this date, from the pre-fetched map
                    $latestPrice = $priceMap[$this->investmentService->priceBatchKey((int) $investmentId, $carbonEndOfMonth)] ?? null;

                    if ($latestPrice === null) {
                        return null;
                    }

                    return $quantity->multipliedBy($latestPrice);
                }
            );

            // Here we intentionally store zero values, as it's valid to have a zero value for a month
            // and we don't want to get stuck with a previous non-zero value
            $results->push([
                'date' => $carbonEndOfMonth->clone()->startOfMonth(),
                'user_id' => $this->accountEntity->user_id,
                'account_entity_id' => $this->accountEntity->id,
                'transaction_type' => 'investment_value',
                'data_type' => 'forecast',
                'amount' => (string) $amount,
            ]);

            // Store the number of currently processed transactions
            $currentTransactionCount = $transactions->count();
        }

        return $results;
    }

    /**
     * Get the monthly summary data for the budget of the account (accountEntity) provided at
     * class level, or the account-agnostic bucket if none is provided (FR-3).
     *
     * Reads only active, standalone Budget rows attributed to this exact bucket (a row's own
     * account_id must match $this->accountEntity, or be null when no account is provided) -
     * mirroring how getAccountBalanceForecastData() filters on transactionSchedule.active.
     * Amounts come from BudgetService::monthlyAmounts(): in the current month, only the part of
     * each budget not yet used up by recorded transactions.
     */
    private function getAccountBalanceBudgetData(): Collection
    {
        $budgets = Budget::query()
            ->where('user_id', $this->user->id)
            ->where('active', true)
            ->when(
                $this->accountEntity,
                fn ($query) => $query->where('account_id', $this->accountEntity->id),
                fn ($query) => $query->whereNull('account_id')
            )
            ->get();

        // If no budgets are found, we can return an empty collection
        if ($budgets->isEmpty()) {
            return new Collection();
        }

        // BudgetService/RecurrenceRuleService type-hint Illuminate\Support\Carbon (not this
        // file's Carbon\Carbon import) - Carbon::now() here would be the wrong, incompatible type.
        $horizonStart = \Illuminate\Support\Carbon::now()->startOfMonth();
        $horizonEnd = $this->user->end_date;
        $consumption = $this->budgetService->currentMonthConsumption($this->user);

        // Sum every budget's contribution per month and flow, so multiple budgets landing in the
        // same month are combined rather than overwriting each other. Income and expense budgets
        // get separate rows (cash plan, shared layer B); their sum is the single net row.
        $amountsByMonthAndFlow = [];

        foreach ($budgets as $budget) {
            $flow = $budget->transaction_type->amountMultiplier() < 0 ? 'expense' : 'income';

            foreach ($this->budgetService->monthlyAmounts($budget, $horizonStart, $horizonEnd, $consumption) as $month => $amount) {
                $amountsByMonthAndFlow[$month][$flow] = ($amountsByMonthAndFlow[$month][$flow] ?? BigDecimal::zero())->plus($amount);
            }
        }

        $results = new Collection();

        foreach ($amountsByMonthAndFlow as $month => $amountsByFlow) {
            foreach ($amountsByFlow as $flow => $amount) {
                // Don't store zero values
                if ($amount->isZero()) {
                    continue;
                }

                $results->push([
                    'date' => Carbon::createFromFormat('Y-m-d', $month),
                    'user_id' => $this->user->id,
                    'account_entity_id' => $this->accountEntity?->id,
                    'transaction_type' => 'account_balance',
                    'data_type' => 'budget',
                    'flow' => $flow,
                    'amount' => (string) $amount,
                ]);
            }
        }

        return $results;
    }
}
