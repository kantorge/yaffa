<?php

use App\Models\Account;
use App\Models\AccountEntity;
use App\Models\AccountMonthlySummary;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\Transaction;
use App\Models\User;
use App\Events\TransactionUpdated;
use App\Enums\TransactionType;
use App\Jobs\CalculateAccountMonthlySummary;
use App\Listeners\ProcessTransactionUpdated;
use App\Services\BudgetService;
use App\Services\InvestmentService;
use App\Services\TransactionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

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

it('converts by the account\'s current currency after it changed', function () {
    $eur = Currency::factory()->for($this->user)->fromIsoCodes(['EUR'])->create(['base' => null, 'auto_update' => false]);
    CurrencyRate::factory()->betweenCurrencies($eur, $this->usd)->create(['date' => '2026-03-10', 'rate' => 1.2]);
    $category = ($this->category)();
    $account = ($this->account)();
    $budget = remainderBudget($this->user, $category, null, 300);
    $transaction = remainderActual($this->user, $account, $this->payee, $category, 100);
    Transaction::whereKey($transaction->id)->update(['currency_id' => $this->usd->id]);

    expect(remainderAmounts($budget)['2026-03-01'])->toBe(-200.0);

    $account->config->update(['currency_id' => $eur->id]);

    expect(remainderAmounts($budget)['2026-03-01'])->toBe(-180.0);
});

it('nets a refund on one account against spending on another for a row without an account', function () {
    $category = ($this->category)();
    $account = ($this->account)();
    $scoped = remainderBudget($this->user, $category, $account, 50);
    $budget = remainderBudget($this->user, $category, null, 300);
    remainderActual($this->user, $account, $this->payee, $category, 150);
    remainderActual($this->user, ($this->account)(), $this->payee, $category, 40, 'deposit');

    // The row for the account takes its 50 first; 100 spent and 40 refunded are left
    expect(remainderAmounts($scoped)['2026-03-01'])->toBe(0.0)
        ->and(remainderAmounts($budget)['2026-03-01'])->toBe(-240.0);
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
    remainderBudget($this->user, $category, null, 300);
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
    $category = ($this->category)();
    remainderBudget($this->user, $category, null, 300);
    $transaction = remainderActual($this->user, ($this->account)(), $this->payee, $category, 10, 'withdrawal', '2026-02-05');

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

/** The stored budget rows of this month for one bucket (null: the bucket without an account) */
function storedBudget(User $user, ?AccountEntity $account = null, string $month = '2026-03-01'): float
{
    return (float) DB::table('account_monthly_summaries')
        ->where('user_id', $user->id)
        ->where('account_entity_id', $account?->id)
        ->where('data_type', 'budget')
        ->where('date', $month)
        ->sum('amount');
}

function runBudgetTask(User $user): void
{
    (new CalculateAccountMonthlySummary($user, 'account_balance-budget'))->handle(app(InvestmentService::class), app(BudgetService::class));
}

it('refreshes the bucket without an account when a budget for an account is added, changed or deleted', function () {
    $account = ($this->account)();
    $category = ($this->category)();
    remainderBudget($this->user, $category, null, 300);
    remainderActual($this->user, $account, $this->payee, $category, 80);
    runBudgetTask($this->user);
    expect(storedBudget($this->user))->toBe(-220.0);

    // The new budget takes over the 80 spent on its account
    $service = app(BudgetService::class);
    $budget = $service->store($this->user, [
        'category_id' => $category->id, 'account_id' => $account->id, 'transaction_type' => 'withdrawal', 'amount' => 100,
        'frequency' => 'MONTHLY', 'interval' => 1, 'start_date' => '2026-01-01', 'active' => true,
    ]);
    expect(storedBudget($this->user))->toBe(-300.0)
        ->and(storedBudget($this->user, $account))->toBe(-20.0);

    // It covers only 50 of the 80; the rest uses up the budget without an account
    $service->update($budget, ['amount' => 50]);
    expect(storedBudget($this->user))->toBe(-270.0)
        ->and(storedBudget($this->user, $account))->toBe(0.0);

    $service->delete($budget);
    expect(storedBudget($this->user))->toBe(-220.0);
});

it('refreshes the budget buckets when the category tree changes', function () {
    $account = ($this->account)();
    $parent = ($this->category)();
    $child = ($this->category)();
    remainderBudget($this->user, $parent, null, 300);
    remainderActual($this->user, $account, $this->payee, $child, 80);
    runBudgetTask($this->user);
    expect(storedBudget($this->user))->toBe(-300.0);

    // As a subcategory without a budget, its spending uses up the parent's budget
    $child->update(['parent_id' => $parent->id]);
    expect(storedBudget($this->user))->toBe(-220.0);

    // The database deletes the budgets of a deleted category
    $unused = ($this->category)();
    remainderBudget($this->user, $unused, null, 40);
    runBudgetTask($this->user);
    expect(storedBudget($this->user))->toBe(-260.0);
    $unused->delete();
    expect(storedBudget($this->user))->toBe(-220.0);
});

it('refreshes the bucket without an account when an account changes currency', function () {
    $eur = Currency::factory()->for($this->user)->fromIsoCodes(['EUR'])->create(['base' => null, 'auto_update' => false]);
    CurrencyRate::factory()->betweenCurrencies($eur, $this->usd)->create(['date' => '2026-03-10', 'rate' => 1.2]);
    $category = ($this->category)();
    $account = ($this->account)();
    remainderBudget($this->user, $category, null, 300);
    remainderActual($this->user, $account, $this->payee, $category, 100);
    runBudgetTask($this->user);
    expect(storedBudget($this->user))->toBe(-200.0);

    $this->actingAs($this->user)->patchJson(route('api.v1.accounts.update', $account), [
        'name' => $account->name, 'active' => 1, 'config_type' => 'account',
        'config' => ['opening_balance' => 0, 'account_group_id' => $account->config->account_group_id, 'currency_id' => $eur->id],
    ])->assertOk();

    expect(storedBudget($this->user))->toBe(-180.0);
});

it('keeps the opening balance first when a partial rebuild reaches it', function (string $date) {
    $account = ($this->account)();
    $account->config->update(['opening_balance' => 1000]);
    $run = fn (?Carbon $from = null, ?Carbon $to = null) => (new CalculateAccountMonthlySummary($this->user, 'account_balance-fact', $account->fresh(), $from, $to))
        ->handle(app(InvestmentService::class), app(BudgetService::class));
    $run(); // no transactions: the opening balance is stored in February

    remainderActual($this->user, $account, $this->payee, ($this->category)(), 100, 'withdrawal', $date);
    $run(Carbon::parse($date)->startOfMonth(), Carbon::parse($date)->endOfMonth());

    $rows = AccountMonthlySummary::where('account_entity_id', $account->id)->where('data_type', 'fact')
        ->where('transaction_type', 'account_balance')->orderBy('date')->get();
    expect($rows->map(fn ($row) => [$row->date->format('Y-m-d'), $row->flow, $row->amount->getAmount()->toFloat()])->all())->toBe([
        [Carbon::parse($date)->startOfMonth()->subMonth()->format('Y-m-d'), null, 1000.0],
        [Carbon::parse($date)->startOfMonth()->format('Y-m-d'), 'expense', -100.0],
    ]);
})->with(['in its month' => '2026-02-10', 'before its month' => '2025-12-10', 'after its month' => '2026-03-05']);

it('refreshes the budget buckets when categories are merged', function (string $action) {
    $source = ($this->category)();
    $target = ($this->category)();
    remainderBudget($this->user, $target, null, 300);
    remainderActual($this->user, ($this->account)(), $this->payee, $source, 80);
    runBudgetTask($this->user);
    expect(storedBudget($this->user))->toBe(-300.0);

    $this->actingAs($this->user)->post(route('categories.merge.submit'), [
        'category_source' => $source->id, 'category_target' => $target->id, 'action' => $action,
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect(storedBudget($this->user))->toBe(-220.0);
})->with(['delete', 'close']);

it('queues the refresh only after an open database transaction is committed', function () {
    Bus::fake();

    DB::transaction(function () {
        app(BudgetService::class)->recalculateBudgetBuckets($this->user);
        Bus::assertNothingBatched();
    });

    Bus::assertBatchCount(1);
});

it('holds a lock on the bucket from the delete to the insert, so two workers never double it', function () {
    remainderBudget($this->user, ($this->category)(), null, 300);
    runBudgetTask($this->user);

    $key = CalculateAccountMonthlySummary::lockKey($this->user->id, 'account_balance-budget', null);
    $free = [];
    DB::listen(function ($query) use (&$free, $key) {
        if (preg_match('/^(delete from|insert into) `account_monthly_summaries`/', $query->sql, $match)) {
            $free[$match[1]] = Cache::lock($key, 1)->get();
        }
    });
    runBudgetTask($this->user);

    expect($free)->toBe(['delete from' => false, 'insert into' => false])
        ->and(storedBudget($this->user, null, '2026-04-01'))->toBe(-300.0)
        // Released afterwards
        ->and(Cache::lock($key, 1)->get())->toBeTrue();
});

it('keeps the previous rows when a rebuild stops between the delete and the insert', function () {
    $budget = remainderBudget($this->user, ($this->category)(), null, 300);
    runBudgetTask($this->user);
    $budget->update(['amount' => 500]);

    $interrupt = true;
    DB::listen(function ($query) use (&$interrupt) {
        if ($interrupt && str_starts_with($query->sql, 'delete from `account_monthly_summaries`')) {
            throw new RuntimeException('interrupted');
        }
    });

    expect(fn () => runBudgetTask($this->user))->toThrow(RuntimeException::class, 'interrupted')
        ->and(storedBudget($this->user, null, '2026-04-01'))->toBe(-300.0);

    $interrupt = false;
    runBudgetTask($this->user);
    expect(storedBudget($this->user, null, '2026-04-01'))->toBe(-500.0);
});

it('does not refresh the budget buckets for a transfer or without an active budget', function () {
    $account = ($this->account)();
    $category = ($this->category)();
    $withdrawal = remainderActual($this->user, $account, $this->payee, $category, 10);
    $transfer = Transaction::factory()->for($this->user)->transfer($this->user)->create(['date' => '2026-03-05', 'schedule' => false]);

    Bus::fake();
    app(TransactionService::class)->recalculateMonthlySummaries($withdrawal->fresh());
    Bus::assertNothingBatched();

    remainderBudget($this->user, $category, null, 300);
    app(TransactionService::class)->recalculateMonthlySummaries($transfer->fresh());
    (new ProcessTransactionUpdated())->handle(new TransactionUpdated($transfer->fresh(), []));
    Bus::assertNothingBatched();

    // It was a withdrawal before the change, so it no longer uses up a budget
    (new ProcessTransactionUpdated())->handle(new TransactionUpdated($transfer->fresh(), ['transaction' => ['transaction_type' => TransactionType::WITHDRAWAL]]));
    Bus::assertBatched(fn ($batch) => str_contains($batch->name, 'account_balance-budget'));
});

it('refreshes the old account\'s bucket when a current-month transaction moves to another account', function () {
    [$old, $new] = [($this->account)(), ($this->account)()];
    $category = ($this->category)();
    remainderBudget($this->user, $category, null, 300);
    $transaction = remainderActual($this->user, $new, $this->payee, $category, 10);

    Bus::fake();
    (new ProcessTransactionUpdated())->handle(new TransactionUpdated($transaction->fresh(), ['config' => ['account_from_id' => $old->id]]));

    $accounts = Bus::batched(fn ($batch) => str_contains($batch->name, 'account_balance-budget'))
        ->flatMap(fn ($batch) => $batch->jobs)
        ->map(fn ($job) => (fn () => $this->accountEntity?->id)->call($job));
    expect($accounts)->toContain($old->id, $new->id, null);
});
