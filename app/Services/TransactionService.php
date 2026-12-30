<?php

namespace App\Services;

use App\Enums\TransactionType as TransactionTypeEnum;
use App\Jobs\CalculateAccountMonthlySummary;
use App\Models\Account;
use App\Models\AccountEntity;
use App\Models\Transaction;
use App\Models\TransactionDetailInvestment;
use App\Models\TransactionDetailStandard;
use App\Models\TransactionSchedule;
use App\Models\User;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class TransactionService
{
    /**
     * Create a new standalone transaction from a scheduled transaction
     * - clone all the related models
     * - use the next scheduled date as the transaction date
     * - remove the schedule flag from the transaction
     * - adjust the next date of the original transaction
     */
    public function enterScheduleInstance(Transaction $transaction): void
    {
        // Snapshot next_date as the caller observed it, before acquiring the lock below -
        // used to detect whether a concurrent execution already advanced past it.
        $observedNextDate = $transaction->loadMissing('transactionSchedule')->transactionSchedule->next_date;

        DB::transaction(function () use ($transaction, $observedNextDate) {
            // Lock the schedule row for the duration of this transaction, so that two
            // overlapping executions for the same due schedule (e.g. a redelivered or
            // duplicated queue job) can't both read next_date before either one advances
            // it, which would otherwise record the same occurrence twice.
            /** @var TransactionSchedule $schedule */
            $schedule = TransactionSchedule::query()
                ->where('transaction_id', $transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            // A concurrent execution already recorded and advanced this occurrence while
            // we were waiting for the lock - nothing left to do.
            if (! ($schedule->next_date?->equalTo($observedNextDate) ?? $observedNextDate === null)) {
                return;
            }

            // Clone the transaction using cloner
            /** @var Transaction $newTransaction */
            $newTransaction = $transaction->duplicate();

            // Set the date to the next scheduled date
            $newTransaction->date = $schedule->next_date;

            // Remove the schedule flag
            $newTransaction->schedule = false;

            // Save the new transaction
            $newTransaction->save();

            // Merge transaction items if the user's setting is enabled
            (new TransactionItemMergeService())->mergeIfEnabled($newTransaction);

            // Adjust the next date of the original transaction - if this fails, roll back
            // the cloned transaction too, so the schedule stays due and is retried as a
            // single clean attempt instead of accumulating duplicates.
            if (! $schedule->skipNextInstance()) {
                throw new RuntimeException('Unable to advance transaction schedule ' . $schedule->id . ' after recording an instance.');
            }
        });
    }

    /**
     * Get the currency ID associated with the transaction, based on its config
     */
    public function getTransactionCurrencyId(Transaction $transaction): ?int
    {
        if ($transaction->isStandard()) {
            return $this->getStandardConfigCurrencyId($transaction);
        }
        if ($transaction->isInvestment()) {
            return $this->getInvestmentConfigCurrencyId($transaction);
        }
        return null;
    }

    private function getStandardConfigCurrencyId(Transaction $transaction): ?int
    {
        $transaction->loadMissing([
            'config',
            'config.accountFrom',
            'config.accountTo',
            'config.accountFrom.config',
            'config.accountTo.config',
        ]);

        /** @var TransactionDetailStandard|null $config */
        $config = $this->getStandardConfig($transaction);

        if ($config === null) {
            return null;
        }

        if ($transaction->transaction_type === TransactionTypeEnum::DEPOSIT) {
            return $this->getAccountCurrencyIdFromEntity($config->accountTo);
        }
        if ($transaction->transaction_type === TransactionTypeEnum::WITHDRAWAL) {
            return $this->getAccountCurrencyIdFromEntity($config->accountFrom);
        }

        return null;
    }

    private function getInvestmentConfigCurrencyId(Transaction $transaction): ?int
    {
        $transaction->loadMissing([
            'config',
            'config.account',
            'config.account.config',
        ]);

        /** @var TransactionDetailInvestment|null $config */
        $config = $this->getInvestmentConfig($transaction);

        if ($config === null) {
            return null;
        }

        return $this->getAccountCurrencyIdFromEntity($config->account);
    }

    /**
     * Get the monetary value associated with the cash flow of the transaction, computed
     * exactly end-to-end (Money) all the way through to Transaction::cashflow_value's
     * write path - see FR-7.
     */
    public function getTransactionCashFlow(Transaction $transaction): ?Money
    {
        if ($transaction->isStandard()) {
            return $this->getStandardConfigCashFlow($transaction);
        }
        if ($transaction->isInvestment()) {
            return $this->getInvestmentConfigCashFlow($transaction);
        }
        return null;
    }

    private function getStandardConfigCashFlow(Transaction $transaction): ?Money
    {
        $transaction->loadMissing([
            'config',
        ]);

        /** @var TransactionDetailStandard|null $config */
        $config = $this->getStandardConfig($transaction);

        if ($config === null) {
            return null;
        }

        if ($transaction->transaction_type === TransactionTypeEnum::DEPOSIT) {
            return $config->amount_from;
        }
        if ($transaction->transaction_type === TransactionTypeEnum::WITHDRAWAL) {
            return $config->amount_from->negated();
        }

        return null;
    }

    private function getInvestmentConfigCashFlow(Transaction $transaction): ?Money
    {
        $transaction->loadMissing([
            'config',
        ]);

        /** @var TransactionDetailInvestment|null $config */
        $config = $this->getInvestmentConfig($transaction);

        if ($config === null) {
            return null;
        }

        $multiplier = $transaction->transaction_type->amountMultiplier();

        // Build the cash flow from whichever terms are present, exactly (Money/BigDecimal),
        // treating a missing (nullable) field as no contribution - same as the previous
        // float expression, where a null operand was implicitly treated as 0.
        //
        // $multiplier is null for ADD_SHARES/REMOVE_SHARES (they have no price/quantity-driven
        // cash amount - the quantity change itself isn't a cash flow), but a fee can still be
        // recorded against them (see investment-transactions.md's "Optional properties:
        // commission, tax" for both). Only the price*quantity term needs a multiplier; a
        // commission/tax term below still applies without one, so a fee on one of these two
        // types isn't silently dropped from the account's cash flow.
        $terms = [];

        if ($multiplier !== null && $config->price !== null && $config->quantity !== null) {
            $terms[] = $config->price->multipliedBy($config->quantity, RoundingMode::HalfUp)->multipliedBy($multiplier);
        }
        if ($config->dividend !== null) {
            $terms[] = $config->dividend;
        }
        if ($config->tax !== null) {
            $terms[] = $config->tax->negated();
        }
        if ($config->commission !== null) {
            $terms[] = $config->commission->negated();
        }

        if ($terms === []) {
            return null;
        }

        // Legacy data: an investment transaction whose account currency no longer matches
        // its investment's currency (one of the two was changed after this transaction was
        // recorded - TransactionRequest::accountInvestmentCurrencyMatchRule() blocks this
        // for new transactions, but can't fix rows that already existed). Money::plus()
        // would throw MoneyMismatchException combining them - treat this the same as
        // "cannot compute" (same as a missing operand above) instead of letting the
        // exception escape.
        $firstCurrency = $terms[0]->getCurrency();
        foreach ($terms as $term) {
            if (! $term->getCurrency()->isEqualTo($firstCurrency)) {
                Log::warning('Investment transaction cash flow spans mismatched currencies (legacy data)', [
                    'transaction_id' => $transaction->id,
                ]);

                return null;
            }
        }

        return array_reduce(
            array_slice($terms, 1),
            fn (Money $carry, Money $term) => $carry->plus($term),
            $terms[0]
        );
    }

    /**
     * This function is used to initiate the recalculation of the monthly summaries,
     * based on the creation or any change of a transaction.
     * The function will trigger the relevant job or jobs to recalculate the summaries.
     */
    public function recalculateMonthlySummaries(Transaction $transaction): void
    {
        if ($transaction->isStandard()) {
            $this->recalculateSummaryStandard($transaction);
        } elseif ($transaction->isInvestment()) {
            $this->recalculateSummaryInvestment($transaction);
        }
    }

    /**
     * This function will initiate the recalculation of the monthly summaries for standard transactions,
     * based on the properties of the given transaction. (transaction type, schedule)
     */
    private function recalculateSummaryStandard(Transaction $transaction): void
    {
        $transaction->loadMissing([
            'config',
            'config.accountFrom',
            'config.accountTo',
        ]);

        /** @var TransactionDetailStandard|null $config */
        $config = $this->getStandardConfig($transaction);

        if ($config === null) {
            return;
        }

        /** @var AccountEntity|null $accountFrom */
        $accountFrom = $config->accountFrom;

        /** @var AccountEntity|null $accountTo */
        $accountTo = $config->accountTo;

        if (!$transaction->schedule) {
            // This is a simple transaction with no schedule attached
            // We need to recalculate only the given month for one or both accounts
            if ($accountFrom?->isAccount()) {
                $job = new CalculateAccountMonthlySummary(
                    $transaction->user,
                    'account_balance-fact',
                    $accountFrom,
                    $transaction->date->clone()->startOfMonth(),
                    $transaction->date->clone()->endOfMonth()
                );

                // As this is a relatively quick job, affecting only one month and no schedules, we can use dispatch_sync
                dispatch_sync($job);
            }

            if ($accountTo?->isAccount()) {
                $job = new CalculateAccountMonthlySummary(
                    $transaction->user,
                    'account_balance-fact',
                    $accountTo,
                    $transaction->date->clone()->startOfMonth(),
                    $transaction->date->clone()->endOfMonth()
                );

                // As this is a relatively quick job, affecting only one month and no schedules, we can use dispatch_sync
                dispatch_sync($job);
            }

            // Transfers never use up a budget
            if ($transaction->transaction_type !== TransactionTypeEnum::TRANSFER && $transaction->date->isSameMonth(now())) {
                $this->recalculateCurrentMonthBudgets($transaction->user, [$accountFrom, $accountTo]);
            }

            return;
        }

        // This is a scheduled transaction
        // We need to recalculate the entire forecast for one or both accounts
        // We don't know how long the schedule will be, so we need to dispatch the job to the queue
        if ($accountFrom?->isAccount()) {
            CalculateAccountMonthlySummary::dispatchNamed($transaction->user, 'account_balance-forecast', $accountFrom);
        }

        if ($accountTo?->isAccount()) {
            CalculateAccountMonthlySummary::dispatchNamed($transaction->user, 'account_balance-forecast', $accountTo);
        }
    }

    /**
     * The current month's budget rows count only the unspent remainder, which depends on this
     * month's recorded transactions: refresh the budget buckets those transactions can use up,
     * the given accounts' own and the bucket without an account.
     *
     * @param array<int, AccountEntity|null> $accountEntities
     */
    public function recalculateCurrentMonthBudgets(User $user, array $accountEntities): void
    {
        if (!$user->budgets()->where('active', true)->exists()) {
            return;
        }

        $accounts = collect($accountEntities)
            ->filter(fn (?AccountEntity $accountEntity) => $accountEntity?->isAccount())
            ->unique('id');

        foreach ($accounts as $accountEntity) {
            CalculateAccountMonthlySummary::dispatchNamed($user, 'account_balance-budget', $accountEntity);
        }

        CalculateAccountMonthlySummary::dispatchNamed($user, 'account_balance-budget');
    }

    private function recalculateSummaryInvestment(Transaction $transaction): void
    {
        $transaction->loadMissing([
            'config',
            'config.account',
        ]);

        /** @var TransactionDetailInvestment|null $config */
        $config = $this->getInvestmentConfig($transaction);

        if ($config === null) {
            return;
        }

        /** @var AccountEntity $account */
        $account = $config->account;

        $this->recalculateInvestmentSummaries($transaction->user, $account, $transaction->date);
    }

    /**
     * Refresh the summaries of an account after a change of an investment transaction.
     *
     * @param Carbon|null ...$dates The dates the transaction had before and after the change; none for a schedule
     */
    public function recalculateInvestmentSummaries(User $user, AccountEntity $account, ?Carbon ...$dates): void
    {
        $months = collect($dates)
            ->filter()
            ->map(fn (Carbon $date) => $date->clone()->startOfMonth())
            ->unique(fn (Carbon $month) => $month->format('Y-m'));

        if ($months->isEmpty()) {
            // A scheduled transaction has no date, and changes only the forecast
            CalculateAccountMonthlySummary::dispatchNamed($user, 'account_balance-forecast', $account);
        } else {
            // The investment value is cumulative: every month from the first affected one changes
            CalculateAccountMonthlySummary::dispatchNamed($user, 'investment_value-fact', $account, $months->min());

            // The cash flow changes only in the affected months
            foreach ($months as $month) {
                CalculateAccountMonthlySummary::dispatchNamed(
                    $user,
                    'account_balance-fact',
                    $account,
                    $month,
                    $month->clone()->endOfMonth()
                );
            }
        }

        // We always need to recalculate the entire forecast for the account, as the baseline changes
        CalculateAccountMonthlySummary::dispatchNamed($user, 'investment_value-forecast', $account);
    }

    private function getStandardConfig(Transaction $transaction): ?TransactionDetailStandard
    {
        $config = $transaction->config;

        if (!$config instanceof TransactionDetailStandard) {
            return null;
        }

        return $config;
    }

    private function getInvestmentConfig(Transaction $transaction): ?TransactionDetailInvestment
    {
        $config = $transaction->config;

        if (!$config instanceof TransactionDetailInvestment) {
            return null;
        }

        return $config;
    }

    private function getAccountCurrencyIdFromEntity(?AccountEntity $accountEntity): ?int
    {
        if ($accountEntity === null || !$accountEntity->isAccount()) {
            return null;
        }

        $accountConfig = $accountEntity->config;

        if (!$accountConfig instanceof Account) {
            return null;
        }

        return $accountConfig->currency_id;
    }
}
