<?php

use App\Jobs\CalculateAccountMonthlySummary;
use App\Models\Account;
use App\Models\AccountEntity;
use App\Models\AccountMonthlySummary;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

require_once __DIR__ . '/../Fixtures/cashflowFixture.php';

/**
 * The cash plan never contradicts the cash flow report (cash plan spec, "Consistency contract").
 * Data: the cash flow regression fixture (two accounts, one in EUR; schedules with a transfer and
 * an investment purchase; budgets with and without an account), plus spending already recorded
 * this month, a budgeted category without history and an inactive account with history.
 */
afterEach(fn () => Carbon::setTestNow());

function cashPlanActual(User $user, AccountEntity $account, AccountEntity $payee, Category $category, float $amount, string $date): void
{
    $transaction = Transaction::factory()->for($user)->withdrawal($user)->create(['date' => $date, 'schedule' => false]);
    $transaction->config->update(['account_from_id' => $account->id, 'account_to_id' => $payee->id, 'amount_from' => $amount, 'amount_to' => $amount]);
    $transaction->transactionItems()->delete();
    $transaction->transactionItems()->create(['category_id' => $category->id, 'amount' => $amount]);
}

/**
 * @return array{0: AccountEntity, 1: AccountEntity, 2: AccountEntity, 3: Category}
 */
function buildCashPlanFixture(?Closure $extend = null): array
{
    $inactive = null;
    $unknown = null;
    [$accountA, $accountB] = buildCashflowFixture(function (User $user, AccountEntity $a, AccountEntity $b, Category $category, AccountEntity $payee) use (&$inactive, &$unknown, $extend) {
        cashPlanActual($user, $a, $payee, $category, 80, '2026-03-08');

        $inactive = AccountEntity::factory()->for($user)
            ->for(Account::factory()->withUser($user)->state(['currency_id' => $a->config->currency_id, 'opening_balance' => 0]), 'config')
            ->create(['name' => 'Closed', 'active' => false]);
        cashPlanActual($user, $inactive, $payee, $category, 500, '2026-01-05');

        $unknown = Category::factory()->for($user)->create(['parent_id' => null]);
        Budget::factory()->create([
            'user_id' => $user->id, 'category_id' => $unknown->id, 'account_id' => null,
            'transaction_type' => 'withdrawal', 'amount' => 50, 'frequency' => 'MONTHLY', 'interval' => 1,
            'start_date' => '2026-01-01', 'end_date' => null, 'count' => null, 'inflation' => null, 'active' => true,
        ]);

        if ($extend !== null) {
            $extend($user, $a, $b, $category, $payee);
        }
    });

    return [$accountA, $accountB, $inactive, $unknown];
}

it('matches the cash flow report month by month, in total and per account', function () {
    [$accountA, $accountB] = buildCashPlanFixture();

    $plan = $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json();
    $cashflow = fn (?AccountEntity $account) => collect(
        $this->getJson(route('api.v1.reports.cashflow', array_filter(['withForecast' => 1, 'accountEntity' => $account?->id])))->json('chartData')
    )->keyBy('month');

    expect($plan['run']['horizon'])->toBe(['from' => '2026-03-01', 'to' => '2026-09-01']);

    // Household figures are the cash flow report's own
    $all = $cashflow(null);
    foreach ($plan['total']['months'] as $month) {
        expect($month['net'])->toEqualWithDelta($all[$month['month']]['account_balance'], 0.005)
            ->and($month['balance_end'])->toEqualWithDelta($all[$month['month']]['account_balance_running_total'], 0.005);
    }

    // One account: net − allocated is the cash flow figure for that account. A is in the base
    // currency, so its balance matches too once the cumulative allocated share is taken out.
    $accounts = collect($plan['accounts'])->keyBy('id');
    foreach ([$accountA, $accountB] as $account) {
        $own = $cashflow($account);
        $allocatedSoFar = 0.0;
        foreach ($accounts[$account->id]['months'] as $month) {
            $allocatedSoFar += $month['allocated'];
            expect($month['net_base'] - $month['allocated_base'])->toEqualWithDelta($own[$month['month']]['account_balance'], 0.011);
            if ($account->is($accountA)) {
                expect($month['net'] - $month['allocated'])->toEqualWithDelta($own[$month['month']]['account_balance'], 0.011)
                    ->and($month['balance_end'] - $allocatedSoFar)->toEqualWithDelta($own[$month['month']]['account_balance_running_total'], 0.05);
            }
        }
    }

    // Σ allocated + not assigned = the budget rows without an account
    $nullBucket = AccountMonthlySummary::whereNull('account_entity_id')->where('data_type', 'budget')->get()
        ->groupBy(fn ($row) => $row->date->format('Y-m-d'))
        ->map(fn ($rows) => $rows->sum(fn ($row) => (float) (string) $row->amount->getAmount()));
    foreach ($plan['not_assigned']['months'] as $i => $month) {
        $allocated = $accounts->sum(fn ($account) => $account['months'][$i]['allocated_base']);
        expect($allocated + $month['amount'])->toEqualWithDelta($nullBucket[$month['month']] ?? 0.0, 0.011);
    }
});

it('splits budgets without an account by historical share among active accounts only', function () {
    [$accountA, $accountB, $inactive, $unknown] = buildCashPlanFixture();

    $plan = $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json();
    $allocation = collect($plan['allocation']);

    // History in the last 12 complete months: A 250 USD, B 40 EUR at 1.1 = 44 USD
    expect($allocation->where('account_id', $accountA->id)->first()['share'])->toEqualWithDelta(250 / 294, 0.0001)
        ->and($allocation->where('account_id', $accountB->id)->first()['share'])->toEqualWithDelta(44 / 294, 0.0001)
        ->and($allocation->where('account_id', $inactive->id))->toBeEmpty()
        ->and(collect($plan['accounts'])->pluck('id'))->not->toContain($inactive->id);

    // A budgeted category without history goes to "Not assigned"
    expect($allocation->firstWhere('category_id', $unknown->id))->toMatchArray(['account_id' => null, 'share' => 1])
        ->and($plan['not_assigned']['months'][1])->toBe(['month' => '2026-04-01', 'amount' => -50]);
});

it('gives a gap below zero and otherwise what is safe to invest', function () {
    [$accountA, $accountB] = buildCashPlanFixture(function (User $user, AccountEntity $a, AccountEntity $b, Category $category, AccountEntity $payee) {
        // A starts higher, so it never goes below zero; B spends 1000 EUR a month from April on
        $a->config->update(['opening_balance' => 2000]);
        $transaction = Transaction::factory()->for($user)->withdrawal($user)->create(['date' => null, 'schedule' => true, 'reconciled' => false]);
        $transaction->config->update(['account_from_id' => $b->id, 'account_to_id' => $payee->id, 'amount_from' => 1000, 'amount_to' => 1000]);
        $transaction->transactionSchedule->update([
            'start_date' => '2026-04-01', 'next_date' => '2026-04-01', 'end_date' => null, 'active' => true,
            'count' => null, 'interval' => 1, 'frequency' => 'MONTHLY', 'inflation' => null,
        ]);
    });

    $accounts = collect($this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json('accounts'))->keyBy('id');
    $low = fn (array $account) => collect($account['months'])->sortBy('balance_end')->first();

    expect($accounts[$accountB->id]['verdict'])->toMatchArray([
        'type' => 'gap', 'amount' => -$low($accounts[$accountB->id])['balance_end'], 'month' => $low($accounts[$accountB->id])['month'],
    ])->and($accounts[$accountA->id]['verdict'])->toMatchArray([
        'type' => 'safe_to_invest', 'amount' => $low($accounts[$accountA->id])['balance_end'], 'month' => $low($accounts[$accountA->id])['month'],
    ])->and($accounts[$accountA->id]['band'])->toMatchArray(['min' => null, 'max' => null, 'proposed_min' => null, 'proposal_reason' => 'insufficient_history'])
        ->and($accounts[$accountA->id]['verdict']['provisional'])->toBeTrue();
});

it('writes nothing', function () {
    buildCashPlanFixture();
    $writes = [];
    DB::listen(function ($query) use (&$writes) {
        if (preg_match('/^\s*(insert|update|delete|replace)\b/i', $query->sql)) {
            $writes[] = $query->sql;
        }
    });

    $this->getJson(route('api.v1.reports.cash-plan', ['months' => 24]))->assertOk();

    expect($writes)->toBe([]);
});

it('is busy while a summary task runs', function () {
    $user = User::factory()->create();
    Currency::factory()->for($user)->fromIsoCodes(['USD'])->create(['base' => true]);
    DB::table('job_batches')->insert([
        'id' => 'cash-plan-test', 'name' => CalculateAccountMonthlySummary::batchName($user->id, 'account_balance-budget'),
        'total_jobs' => 1, 'pending_jobs' => 1, 'failed_jobs' => 0, 'failed_job_ids' => '[]',
        'options' => '', 'created_at' => now()->getTimestamp(), 'finished_at' => null,
    ]);
    Sanctum::actingAs($user, ['*']);

    $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->assertJsonPath('result', 'busy');
});

it('validates the horizon and needs a base currency', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user, ['*']);

    $this->getJson(route('api.v1.reports.cash-plan', ['months' => 25]))->assertUnprocessable()->assertJsonValidationErrors('months');
    $this->getJson(route('api.v1.reports.cash-plan'))->assertUnprocessable();
});

it('renders the report page', function () {
    $user = User::factory()->create();
    Currency::factory()->for($user)->fromIsoCodes(['USD'])->create(['base' => true]);

    $this->actingAs($user)->get(route('reports.cash-plan'))
        ->assertOk()
        ->assertSee('id="cashPlanApp"', false)
        ->assertSee('reports/cashplan', false);
});
