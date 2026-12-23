<?php

/**
 * Synthetic data shared by the cash flow regression test and the cash plan consistency test.
 */

use App\Jobs\CalculateAccountMonthlySummary;
use App\Models\Account;
use App\Models\AccountEntity;
use App\Models\AccountMonthlySummary;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\Investment;
use App\Models\InvestmentGroup;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetService;
use App\Services\InvestmentService;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

/**
 * Two accounts (USD base, EUR), recorded transactions, schedules including a transfer and an
 * investment purchase, budgets with and without an account. Summaries are built by running the
 * job directly for every task, as the full recalculation command would.
 *
 * $extend runs before the summaries are built, to add data for one test.
 *
 * @param (Closure(User, AccountEntity, AccountEntity, Category, AccountEntity): void)|null $extend
 * @return array{0: AccountEntity, 1: AccountEntity}
 */
function buildCashflowFixture(?Closure $extend = null): array
{
    Carbon::setTestNow('2026-03-15 12:00:00');

    $user = User::factory()->create(['end_date' => '2026-09-30']);
    $usd = Currency::factory()->for($user)->fromIsoCodes(['USD'])->create(['base' => true, 'auto_update' => false]);
    $eur = Currency::factory()->for($user)->fromIsoCodes(['EUR'])->create(['base' => null, 'auto_update' => false]);
    CurrencyRate::factory()->betweenCurrencies($eur, $usd)->create(['date' => '2026-01-10', 'rate' => 1.1]);
    CurrencyRate::factory()->betweenCurrencies($eur, $usd)->create(['date' => '2026-03-10', 'rate' => 1.2]);

    $category = Category::factory()->for($user)->create(['parent_id' => null]);
    InvestmentGroup::factory()->for($user)->create();

    $accountA = AccountEntity::factory()->for($user)
        ->for(Account::factory()->withUser($user)->state(['currency_id' => $usd->id, 'opening_balance' => 1000]), 'config')
        ->create(['name' => 'Checking', 'active' => true]);
    $accountB = AccountEntity::factory()->for($user)
        ->for(Account::factory()->withUser($user)->state(['currency_id' => $eur->id, 'opening_balance' => 500]), 'config')
        ->create(['name' => 'Savings', 'active' => true]);
    $payee = AccountEntity::factory()->asPayee($user)->create();
    $investment = Investment::factory()->for($user)->withUser($user)->create(['currency_id' => $eur->id]);

    $standard = function (string $type, ?string $date, int $fromId, int $toId, float $from, float $to) use ($user, $category): Transaction {
        // The factory creates the TransactionSchedule row itself when schedule is set.
        $transaction = Transaction::factory()->for($user)->{$type}($user)->create(
            $date === null ? ['date' => null, 'schedule' => true, 'reconciled' => false] : ['date' => $date, 'schedule' => false]
        );
        $transaction->config->update([
            'account_from_id' => $fromId, 'account_to_id' => $toId, 'amount_from' => $from, 'amount_to' => $to,
        ]);
        $transaction->transactionItems()->delete();
        if ($type !== 'transfer') {
            $transaction->transactionItems()->create(['category_id' => $category->id, 'amount' => $from]);
        }

        return $transaction;
    };

    $monthly = fn (Transaction $transaction, string $next, string $end) => $transaction->transactionSchedule->update([
        'start_date' => $next, 'next_date' => $next, 'end_date' => $end, 'active' => true,
        'count' => null, 'interval' => 1, 'frequency' => 'MONTHLY', 'inflation' => null,
    ]);

    // Recorded transactions
    $standard('withdrawal', '2026-01-20', $accountA->id, $payee->id, 250, 250);
    $standard('deposit', '2026-03-05', $payee->id, $accountA->id, 300, 300);
    $standard('withdrawal', '2026-02-10', $accountB->id, $payee->id, 40, 40);
    $standard('transfer', '2026-02-15', $accountA->id, $accountB->id, 100, 90);

    // Schedules
    $monthly($standard('withdrawal', null, $accountA->id, $payee->id, 100, 100), '2026-03-20', '2026-08-31');
    $monthly($standard('deposit', null, $payee->id, $accountA->id, 1000, 1000), '2026-04-10', '2026-09-30');
    $monthly($standard('transfer', null, $accountA->id, $accountB->id, 200, 180), '2026-03-25', '2026-07-31');

    $buy = Transaction::factory()->for($user)->buy_schedule($user, [
        'account_id' => $accountB->id, 'investment_id' => $investment->id,
        'price' => 10, 'quantity' => 2, 'commission' => 1, 'tax' => 0,
    ])->create();
    $monthly($buy, '2026-04-05', '2026-06-30');

    // Budgets with and without an account, both directions
    $budget = fn (?int $accountId, string $type, float $amount) => Budget::factory()->create([
        'user_id' => $user->id, 'category_id' => $category->id, 'account_id' => $accountId,
        'transaction_type' => $type, 'amount' => $amount, 'frequency' => 'MONTHLY', 'interval' => 1,
        'start_date' => '2026-01-01', 'end_date' => null, 'count' => null, 'inflation' => null, 'active' => true,
    ]);
    $budget($accountA->id, 'withdrawal', 300);
    $budget($accountB->id, 'withdrawal', 50);
    $budget(null, 'withdrawal', 400);
    $budget(null, 'deposit', 120);

    if ($extend !== null) {
        $extend($user, $accountA, $accountB, $category, $payee);
    }

    // Rebuild every summary from scratch, independently of what model events dispatched.
    AccountMonthlySummary::where('user_id', $user->id)->delete();
    $run = fn (string $task, ?AccountEntity $account) => (new CalculateAccountMonthlySummary($user, $task, $account))
        ->handle(app(InvestmentService::class), app(BudgetService::class));
    foreach ($user->accounts()->get() as $account) {
        foreach (['account_balance-fact', 'account_balance-forecast', 'investment_value-fact', 'investment_value-forecast', 'account_balance-budget'] as $task) {
            $run($task, $account);
        }
    }
    $run('account_balance-budget', null);

    Sanctum::actingAs($user, ['*']);

    return [$accountA, $accountB];
}
