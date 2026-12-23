<?php

use App\Models\Account;
use App\Models\AccountEntity;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\Transaction;
use App\Models\User;
use App\Events\TransactionUpdated;
use App\Listeners\ProcessTransactionUpdated;
use App\Services\BudgetService;
use App\Services\TransactionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;

/**
 * Current-month budget remainder (cash plan, shared layer A): BudgetService::monthlyAmounts()
 * with currentMonthConsumption(), following the budget check's remainder rule.
 */
beforeEach(function () {
    Carbon::setTestNow('2026-03-15 12:00:00');

    $this->user = User::factory()->create(['end_date' => '2026-06-30']);
    $this->usd = Currency::factory()->for($this->user)->fromIsoCodes(['USD'])->create(['base' => true, 'auto_update' => false]);
    $this->payee = AccountEntity::factory()->asPayee($this->user)->create();
    $this->account = fn (?Currency $currency = null) => AccountEntity::factory()->for($this->user)
        ->for(Account::factory()->withUser($this->user)->state(['currency_id' => ($currency ?? $this->usd)->id]), 'config')
        ->create();
    $this->category = fn (?Category $parent = null) => Category::factory()->for($this->user)->create(['parent_id' => $parent?->id]);
});

afterEach(fn () => Carbon::setTestNow());

function remainderBudget(User $user, Category $category, ?AccountEntity $account, float $amount, string $type = 'withdrawal', string $start = '2026-01-01'): Budget
{
    return Budget::factory()->create([
        'user_id' => $user->id, 'category_id' => $category->id, 'account_id' => $account?->id,
        'transaction_type' => $type, 'amount' => $amount, 'frequency' => 'MONTHLY', 'interval' => 1,
        'start_date' => $start, 'end_date' => null, 'count' => null, 'inflation' => null, 'active' => true,
    ]);
}

function remainderActual(User $user, AccountEntity $account, AccountEntity $payee, Category $category, float $amount, string $type = 'withdrawal', string $date = '2026-03-05'): Transaction
{
    $transaction = Transaction::factory()->for($user)->{$type}($user)->create(['date' => $date, 'schedule' => false]);
    [$from, $to] = $type === 'withdrawal' ? [$account->id, $payee->id] : [$payee->id, $account->id];
    $transaction->config->update(['account_from_id' => $from, 'account_to_id' => $to, 'amount_from' => $amount, 'amount_to' => $amount]);
    $transaction->transactionItems()->delete();
    $transaction->transactionItems()->create(['category_id' => $category->id, 'amount' => $amount]);

    return $transaction;
}

/** @return array<string, float> month => signed amount */
function remainderAmounts(Budget $budget): array
{
    $service = app(BudgetService::class);
    $consumption = $service->currentMonthConsumption($budget->user);

    return collect($service->monthlyAmounts($budget->fresh(), Carbon::parse('2026-03-01'), Carbon::parse('2026-05-31'), $consumption))
        ->map(fn ($amount) => $amount->toFloat())
        ->all();
}

it('counts only the unspent part in the current month and leaves other months unchanged', function () {
    $account = ($this->account)();
    $category = ($this->category)();
    $budget = remainderBudget($this->user, $category, null, 300);
    remainderActual($this->user, $account, $this->payee, $category, 100);
    remainderActual($this->user, $account, $this->payee, $category, 40, 'withdrawal', '2026-02-10');

    expect(remainderAmounts($budget))->toBe(['2026-03-01' => -200.0, '2026-04-01' => -300.0, '2026-05-01' => -300.0]);
});

it('gives 0 for an overspent budget, never a reversed sign', function () {
    $category = ($this->category)();
    $budget = remainderBudget($this->user, $category, null, 300);
    remainderActual($this->user, ($this->account)(), $this->payee, $category, 450);

    expect(remainderAmounts($budget)['2026-03-01'])->toBe(0.0);
});

it('uses up an income budget with deposits, not with spending', function () {
    $account = ($this->account)();
    $category = ($this->category)();
    $budget = remainderBudget($this->user, $category, null, 1000, 'deposit');
    remainderActual($this->user, $account, $this->payee, $category, 600, 'deposit');
    remainderActual($this->user, $account, $this->payee, $category, 50);

    expect(remainderAmounts($budget)['2026-03-01'])->toBe(450.0);
});

it('lets a row with an account use up its own actuals before a row without one', function () {
    $account = ($this->account)();
    $category = ($this->category)();
    $scoped = remainderBudget($this->user, $category, $account, 100);
    $unscoped = remainderBudget($this->user, $category, null, 300, 'withdrawal', '2025-01-01');
    remainderActual($this->user, $account, $this->payee, $category, 150);

    expect(remainderAmounts($scoped)['2026-03-01'])->toBe(0.0)
        ->and(remainderAmounts($unscoped)['2026-03-01'])->toBe(-250.0);
});

it('converts actuals in another currency at the current month rate for a row without an account', function () {
    $eur = Currency::factory()->for($this->user)->fromIsoCodes(['EUR'])->create(['base' => null, 'auto_update' => false]);
    CurrencyRate::factory()->betweenCurrencies($eur, $this->usd)->create(['date' => '2026-03-10', 'rate' => 1.2]);
    $category = ($this->category)();
    $budget = remainderBudget($this->user, $category, null, 300);
    remainderActual($this->user, ($this->account)($eur), $this->payee, $category, 100);

    expect(remainderAmounts($budget)['2026-03-01'])->toBe(-180.0);
});

it('applies the remainder rule over the category tree', function () {
    $account = ($this->account)();
    $other = ($this->account)();
    $parent = ($this->category)();
    $unbudgetedChild = ($this->category)($parent);
    $budgetedChild = ($this->category)($parent);
    $scopedChild = ($this->category)($parent);

    $parentBudget = remainderBudget($this->user, $parent, null, 1000);
    $childBudget = remainderBudget($this->user, $budgetedChild, null, 100);
    remainderBudget($this->user, $scopedChild, $account, 50);

    // Spending in a child without a budget reduces the parent's budget
    remainderActual($this->user, $account, $this->payee, $unbudgetedChild, 200);
    // A child with its own budget is covered by that budget only, overspend included
    remainderActual($this->user, $account, $this->payee, $budgetedChild, 250);
    // An actual on an account the child's scoped row does not match moves up to the parent
    remainderActual($this->user, $other, $this->payee, $scopedChild, 70);
    // An actual the scoped row does match stays at the child, beyond its amount
    remainderActual($this->user, $account, $this->payee, $scopedChild, 90);

    expect(remainderAmounts($parentBudget)['2026-03-01'])->toBe(-730.0)
        ->and(remainderAmounts($childBudget)['2026-03-01'])->toBe(0.0);
});

it('refreshes the budget buckets when a current-month transaction is recorded', function () {
    $account = ($this->account)();
    $category = ($this->category)();
    $current = remainderActual($this->user, $account, $this->payee, $category, 10);
    $past = remainderActual($this->user, $account, $this->payee, $category, 10, 'withdrawal', '2026-02-10');

    Bus::fake();
    app(TransactionService::class)->recalculateMonthlySummaries($current->fresh());
    // The account's own bucket and the bucket without an account
    Bus::assertBatchCount(2);
    Bus::assertBatched(fn ($batch) => $batch->name === 'CalculateAccountMonthlySummariesJob-account_balance-budget-' . $this->user->id);

    Bus::fake();
    app(TransactionService::class)->recalculateMonthlySummaries($past->fresh());
    Bus::assertNothingBatched();
});

it('refreshes the budget buckets when a transaction moves out of the current month', function () {
    $transaction = remainderActual($this->user, ($this->account)(), $this->payee, ($this->category)(), 10, 'withdrawal', '2026-02-05');

    Bus::fake();
    (new ProcessTransactionUpdated())->handle(new TransactionUpdated($transaction->fresh(), ['transaction' => ['date' => '2026-03-05']]));

    Bus::assertBatchCount(2);
});

it('does not refresh the budget buckets for a schedule', function () {
    $transaction = Transaction::factory()->for($this->user)->withdrawal($this->user)->create(['date' => null, 'schedule' => true, 'reconciled' => false]);

    Bus::fake();
    (new ProcessTransactionUpdated())->handle(new TransactionUpdated($transaction->fresh(), []));

    expect(Bus::batched(fn ($batch) => str_contains($batch->name, 'account_balance-budget')))->toBeEmpty();
});
