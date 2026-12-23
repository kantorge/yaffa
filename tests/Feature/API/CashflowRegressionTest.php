<?php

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
 * Pins the cash flow response across the cash plan phase 1 refactor (CashflowService extraction
 * and the per-flow summary rows). The golden files were recorded from the pre-refactor code.
 * Set UPDATE_CASHFLOW_GOLDEN=1 to re-record them deliberately.
 */

/**
 * Two accounts (USD base, EUR), recorded transactions, schedules including a transfer and an
 * investment purchase, budgets with and without an account. Summaries are built by running the
 * job directly for every task, as the full recalculation command would.
 *
 * @return array{0: AccountEntity, 1: AccountEntity}
 */
function buildCashflowFixture(): array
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
        ->create(['name' => 'Checking']);
    $accountB = AccountEntity::factory()->for($user)
        ->for(Account::factory()->withUser($user)->state(['currency_id' => $eur->id, 'opening_balance' => 500]), 'config')
        ->create(['name' => 'Savings']);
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

    // Rebuild every summary from scratch, independently of what model events dispatched.
    AccountMonthlySummary::where('user_id', $user->id)->delete();
    $run = fn (string $task, ?AccountEntity $account) => (new CalculateAccountMonthlySummary($user, $task, $account))
        ->handle(app(InvestmentService::class), app(BudgetService::class));
    foreach ([$accountA, $accountB] as $account) {
        foreach (['account_balance-fact', 'account_balance-forecast', 'investment_value-fact', 'investment_value-forecast', 'account_balance-budget'] as $task) {
            $run($task, $account);
        }
    }
    $run('account_balance-budget', null);

    Sanctum::actingAs($user, ['*']);

    return [$accountA, $accountB];
}

it('keeps the cash flow response unchanged', function (string $scenario) {
    [$accountA, $accountB] = buildCashflowFixture();

    $query = match ($scenario) {
        'fact' => [],
        'forecast' => ['withForecast' => 1],
        'forecast-account-a' => ['withForecast' => 1, 'accountEntity' => $accountA->id],
        'forecast-account-b' => ['withForecast' => 1, 'accountEntity' => $accountB->id],
    };

    $json = $this->getJson(route('api.v1.reports.cashflow', $query))->assertOk()->json();
    unset($json['debug']);
    $actual = json_encode($json, JSON_PRETTY_PRINT);

    $path = base_path("tests/Fixtures/cashflow_{$scenario}.json");
    if (getenv('UPDATE_CASHFLOW_GOLDEN') === '1') {
        file_put_contents($path, $actual . "\n");
    }

    expect($actual . "\n")->toBe(file_get_contents($path));
})->after(fn () => Carbon::setTestNow())->with(['fact', 'forecast', 'forecast-account-a', 'forecast-account-b']);

it('splits forecast and budget rows by flow, and leaves fact rows without one', function () {
    [$accountA, $accountB] = buildCashflowFixture();

    $flows = fn (?AccountEntity $account, string $dataType) => AccountMonthlySummary::query()
        ->where('account_entity_id', $account?->id)
        ->where('transaction_type', 'account_balance')
        ->where('data_type', $dataType)
        ->whereDate('date', '2026-04-01')
        ->get()
        ->mapWithKeys(fn (AccountMonthlySummary $row) => [$row->flow => (float) (string) $row->amount->getAmount()])
        ->sortKeys()
        ->all();

    expect($flows($accountA, 'forecast'))->toBe(['expense' => -100.0, 'income' => 1000.0, 'transfer' => -200.0])
        ->and($flows($accountB, 'forecast'))->toBe(['investment' => -21.0, 'transfer' => 180.0])
        ->and($flows($accountA, 'budget'))->toBe(['expense' => -300.0])
        ->and($flows(null, 'budget'))->toBe(['expense' => -400.0, 'income' => 120.0])
        ->and(AccountMonthlySummary::whereNotNull('flow')
            ->where(fn ($query) => $query->where('data_type', 'fact')->orWhere('transaction_type', 'investment_value'))
            ->exists())->toBeFalse();
})->after(fn () => Carbon::setTestNow());

it("returns nothing for another user's account", function () {
    [$accountA] = buildCashflowFixture();
    $otherUser = User::factory()->create();
    Currency::factory()->for($otherUser)->fromIsoCodes(['USD'])->create(['base' => true]);
    Sanctum::actingAs($otherUser, ['*']);

    $this->getJson(route('api.v1.reports.cashflow', ['withForecast' => 1, 'accountEntity' => $accountA->id]))
        ->assertOk()
        ->assertJsonPath('chartData', []);
})->after(fn () => Carbon::setTestNow());

it('returns 422 for a user without a base currency', function () {
    Sanctum::actingAs(User::factory()->create(), ['*']);

    $this->getJson(route('api.v1.reports.cashflow'))->assertUnprocessable();
});
