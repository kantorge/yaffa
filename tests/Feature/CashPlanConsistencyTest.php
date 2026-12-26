<?php

use App\Jobs\CalculateAccountMonthlySummary;
use App\Models\Account;
use App\Models\AccountEntity;
use App\Models\AccountMonthlySummary;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Investment;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CashflowService;
use App\Services\CashPlanService;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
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

/** @return array<string, float> month => the stored budget rows without an account, in cents */
function storedNullBucket(): array
{
    return AccountMonthlySummary::whereNull('account_entity_id')->where('data_type', 'budget')->get()
        ->groupBy(fn ($row) => $row->date->format('Y-m-d'))
        ->map(fn ($rows) => round($rows->sum(fn ($row) => (float) (string) $row->amount->getAmount()), 2))
        ->all();
}

/** @return array<string, float> month => allocated plus not assigned, from the response */
function allocatedAndNotAssigned(array $plan): array
{
    return collect($plan['not_assigned']['months'])
        ->mapWithKeys(fn ($month, $i) => [
            $month['month'] => round(collect($plan['accounts'])->sum(fn ($account) => $account['months'][$i]['allocated_base']) + $month['amount'], 2),
        ])->all();
}

it('splits the stored budget rows, to the cent, also after a budget changed without a rebuild', function () {
    // A third account and odd amounts, so the parts don't round evenly
    [$accountA] = buildCashPlanFixture(function (User $user, AccountEntity $a, AccountEntity $b, Category $category, AccountEntity $payee) {
        $c = AccountEntity::factory()->for($user)
            ->for(Account::factory()->withUser($user)->state(['currency_id' => $a->config->currency_id, 'opening_balance' => 0]), 'config')
            ->create(['active' => true]);
        cashPlanActual($user, $c, $payee, $category, 294, '2026-02-05');
        Budget::where('user_id', $user->id)->whereNull('account_id')->where('amount', 400)->update(['amount' => 400.01]);
    });
    $before = $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json();
    expect(allocatedAndNotAssigned($before))->toEqual(storedNullBucket());

    // A budget edit that the summaries don't have yet changes neither the total nor the split
    Budget::withoutEvents(fn () => Budget::where('user_id', $accountA->user_id)->where('amount', 400.01)->update(['amount' => 4000]));
    $after = $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json();
    expect($after['total']['months'])->toBe($before['total']['months'])
        ->and(allocatedAndNotAssigned($after))->toEqual(storedNullBucket());

    // Nor do deleted budgets: what no live budget explains is not assigned
    Budget::where('user_id', $accountA->user_id)->whereNull('account_id')->toBase()->delete();
    $deleted = $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json();
    expect($deleted['allocation'])->toBe([])
        ->and(allocatedAndNotAssigned($deleted))->toEqual(storedNullBucket());
});

it('leaves out a budget due after the end date, in the end date\'s month', function () {
    [$accountA] = buildCashPlanFixture(function (User $user, AccountEntity $a, AccountEntity $b, Category $category) {
        $user->update(['end_date' => '2026-09-10']);
        Budget::factory()->create([
            'user_id' => $user->id, 'category_id' => $category->id, 'account_id' => null,
            'transaction_type' => 'withdrawal', 'amount' => 70, 'frequency' => 'MONTHLY', 'interval' => 1,
            'start_date' => '2026-01-20', 'end_date' => null, 'count' => null, 'inflation' => null, 'active' => true,
        ]);
    });

    $plan = $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json();
    $spending = fn (string $month) => collect($plan['accounts'])->sum(fn ($account) => collect($account['months'])->firstWhere('month', $month)['allocated_base']);

    expect($plan['run']['horizon']['to'])->toBe('2026-09-01')
        // -400 + 120, and the 70 due on the 20th only while the end date is not reached
        ->and($spending('2026-08-01'))->toEqualWithDelta(-350, 0.001)
        ->and($spending('2026-09-01'))->toEqualWithDelta(-280, 0.001)
        ->and(allocatedAndNotAssigned($plan))->toEqual(storedNullBucket());
});

it('keeps the month-start balance when the end date has passed', function () {
    [$accountA] = buildCashPlanFixture();
    $balance = fn (array $plan) => collect($plan['accounts'])->firstWhere('id', $accountA->id)['current_balance'];
    $before = $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json();

    $accountA->user->update(['end_date' => '2026-02-10']);
    Sanctum::actingAs($accountA->user->fresh(), ['*']);
    $after = $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json();

    // 1000 - 250 - 100, without the 300 received and the 80 spent this month
    expect($balance($before))->toEqual(650)
        ->and($balance($after))->toEqual(650)
        ->and($after['run']['horizon'])->toBe(['from' => null, 'to' => null])
        ->and($after['total']['months'])->toBe([])
        ->and($after['accounts'][0]['months'])->toBe([]);
});

it('treats the opening balance as opening funds without past transactions', function (?string $firstDate) {
    $new = null;
    buildCashPlanFixture(function (User $user, AccountEntity $a, AccountEntity $b, Category $category, AccountEntity $payee) use (&$new, $firstDate) {
        $new = AccountEntity::factory()->for($user)
            ->for(Account::factory()->withUser($user)->state([
                'currency_id' => $a->config->currency_id, 'opening_balance' => 5000, 'cash_band_min' => 100, 'cash_band_max' => 200,
            ]), 'config')
            ->create(['active' => true]);
        if ($firstDate !== null) {
            cashPlanActual($user, $new, $payee, $category, 10, $firstDate);
        }
    });

    $plan = $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json();
    $account = collect($plan['accounts'])->firstWhere('id', $new->id);
    $cashflow = collect($this->getJson(route('api.v1.reports.cashflow', ['withForecast' => 1, 'accountEntity' => $new->id]))->json('chartData'))->keyBy('month');

    expect($account['current_balance'])->toEqual(5000)
        ->and($account['months'][0]['income'])->toEqual(0)
        ->and($account['verdict']['type'])->toBe('safe_to_invest')
        // The cash flow report has it before this month too
        ->and($cashflow['2026-02-01']['account_balance_running_total'])->toEqual(5000);
})->with(['no transactions' => [null], 'first one later' => ['2026-05-10']]);

it('returns the configured precision of the currencies', function () {
    [$accountA, $accountB] = buildCashPlanFixture();
    $accountA->config->currency->update(['generic_decimal_precision' => 0]);

    $plan = $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json();
    $accounts = collect($plan['accounts'])->keyBy('id');

    expect($plan['run']['base_currency']['generic_decimal_precision'])->toBe(0)
        ->and($accounts[$accountA->id]['currency']['generic_decimal_precision'])->toBe(0)
        ->and($accounts[$accountB->id]['currency'])->toHaveKey('generic_decimal_precision');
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

/**
 * A starts higher, so it never goes below zero; B spends 1000 EUR a month from April on.
 */
function cashPlanGapExtension(): Closure
{
    return function (User $user, AccountEntity $a, AccountEntity $b, Category $category, AccountEntity $payee) {
        $a->config->update(['opening_balance' => 2000]);
        $transaction = Transaction::factory()->for($user)->withdrawal($user)->create(['date' => null, 'schedule' => true, 'reconciled' => false]);
        $transaction->config->update(['account_from_id' => $b->id, 'account_to_id' => $payee->id, 'amount_from' => 1000, 'amount_to' => 1000]);
        $transaction->transactionSchedule->update([
            'start_date' => '2026-04-01', 'next_date' => '2026-04-01', 'end_date' => null, 'active' => true,
            'count' => null, 'interval' => 1, 'frequency' => 'MONTHLY', 'inflation' => null,
        ]);
    };
}

it('gives a gap below zero and otherwise what is safe to invest', function () {
    [$accountA, $accountB] = buildCashPlanFixture(cashPlanGapExtension());

    $accounts = collect($this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json('accounts'))->keyBy('id');
    $low = fn (array $account) => collect($account['months'])->sortBy('balance_end')->first();

    expect($accounts[$accountB->id]['verdict'])->toMatchArray([
        'type' => 'gap', 'amount' => -$low($accounts[$accountB->id])['balance_end'], 'month' => $low($accounts[$accountB->id])['month'],
    ])->and($accounts[$accountA->id]['verdict'])->toMatchArray([
        'type' => 'safe_to_invest', 'amount' => $low($accounts[$accountA->id])['balance_end'], 'month' => $low($accounts[$accountA->id])['month'],
    ])->and($accounts[$accountA->id]['band'])->toMatchArray(['min' => null, 'max' => null, 'proposed_min' => null, 'proposal_reason' => 'insufficient_history'])
        ->and($accounts[$accountA->id]['verdict']['provisional'])->toBeTrue();
});

it('reviews no band for an account left out of the review, and keeps it in everything else', function () {
    [$accountA, $accountB] = buildCashPlanFixture(cashPlanGapExtension());
    $before = $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json();

    // B is the account with a gap (below zero, so it counts in the total)
    $accountB->config->update(['cash_plan_included' => false]);
    $after = $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json();

    $accounts = fn (array $plan) => collect($plan['accounts'])->keyBy('id');
    $b = $accounts($after)[$accountB->id];
    expect($b['plan'])->toBe(['included' => false, 'credit_line' => false])
        ->and($b['band'])->toBeNull()
        ->and($b['verdict'])->toBeNull()
        ->and($accounts($before)[$accountB->id]['verdict']['type'])->toBe('gap')
        ->and($before['total']['gap'])->toBeGreaterThan(0)
        // Left out of the totals
        ->and($after['total']['gap'])->toEqual(0)
        ->and($after['total']['safe_to_invest'])->toEqual($before['total']['safe_to_invest'])
        // Everything else is unchanged: the forecast, the history, the allocation and the household figures
        ->and($b['months'])->toBe($accounts($before)[$accountB->id]['months'])
        ->and($b['history'])->toBe($accounts($before)[$accountB->id]['history'])
        ->and($after['total']['months'])->toBe($before['total']['months'])
        ->and($after['allocation'])->toBe($before['allocation'])
        ->and($after['not_assigned'])->toBe($before['not_assigned'])
        ->and($accounts($after)[$accountA->id])->toBe($accounts($before)[$accountA->id]);

    // "Not included" wins over the credit-line flag
    $accountB->config->update(['cash_plan_credit_line' => true]);
    $b = $accounts($this->getJson(route('api.v1.reports.cash-plan'))->json())[$accountB->id];
    expect($b['plan'])->toBe(['included' => false, 'credit_line' => false])
        ->and($b['verdict'])->toBeNull();
});

it('splits the recorded months by flow, investment included, and continues them into the forecast', function () {
    [$accountA, $accountB] = buildCashPlanFixture(function (User $user, AccountEntity $a, AccountEntity $b) {
        $investment = Investment::factory()->for($user)->withUser($user)->create(['currency_id' => $b->config->currency_id]);
        Transaction::factory()->for($user)->buy($user, [
            'account_id' => $b->id, 'investment_id' => $investment->id, 'price' => 10, 'quantity' => 2, 'commission' => 1, 'tax' => 0,
        ])->create(['date' => '2026-02-20', 'schedule' => false]);
    });

    $accounts = collect($this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json('accounts'))->keyBy('id');

    // B (EUR): 40 spent, 90 transferred in, 21 invested in February, its only recorded month
    expect($accounts[$accountB->id]['history'])->toHaveCount(1)
        ->and($accounts[$accountB->id]['history'][0])->toMatchArray([
            'month' => '2026-02-01', 'income' => 0, 'expense' => -40, 'investment' => -21, 'transfers' => 90,
            'recorded' => 29, 'net' => 29, 'balance_end' => 500 + 29,
        ])
        // A (USD): the January spend, the February transfer out and the March deposit make up its history
        ->and(collect($accounts[$accountA->id]['history'])->pluck('month')->all())->toBe(['2026-01-01', '2026-02-01'])
        ->and($accounts[$accountA->id]['history'][1])->toMatchArray(['transfers' => -100, 'expense' => 0, 'income' => 0]);

    foreach ($accounts as $account) {
        // The balance after the last past month is the balance the forecast starts from
        expect(collect($account['history'])->last()['balance_end'])->toEqual($account['current_balance']);
    }
});

it('looks a rate up once per currency and month, however many accounts and flows share it', function () {
    [$accountA] = buildCashPlanFixture();
    $service = new class () extends CashflowService {
        /** @var string[] */
        public array $lookups = [];

        public function getLatestRateFromMap(?int $currencyId, \Carbon\Carbon $date, array $allRatesMap, int $baseCurrencyId): ?string
        {
            $this->lookups[] = $currencyId . '|' . $date->toDateString();

            return parent::getLatestRateFromMap($currencyId, $date, $allRatesMap, $baseCurrencyId);
        }
    };

    $result = $service->monthlyRows($accountA->user, null, true, true);

    expect(count($result['rows']))->toBeGreaterThan(count($service->lookups))
        ->and($service->lookups)->toBe(array_values(array_unique($service->lookups)));
});

it('runs no extra query per budgeted subcategory', function () {
    [$accountA] = buildCashPlanFixture();
    $user = $accountA->user;
    $addBudget = function () use ($user) {
        $child = Category::factory()->for($user)->create(['parent_id' => Category::factory()->for($user)->create(['parent_id' => null])->id]);
        Budget::factory()->create([
            'user_id' => $user->id, 'category_id' => $child->id, 'account_id' => null, 'transaction_type' => 'withdrawal', 'amount' => 10,
            'frequency' => 'MONTHLY', 'interval' => 1, 'start_date' => '2026-01-01', 'end_date' => null, 'count' => null, 'inflation' => null, 'active' => true,
        ]);
    };
    $queries = function () use ($user): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(CashPlanService::class)->run($user, 12);

        return count(DB::getQueryLog());
    };

    $addBudget();
    $queries(); // fills the caches
    $one = $queries();
    $addBudget();
    $addBudget();
    $queries();

    expect($queries())->toBe($one);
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

it('checks for running tasks and reads the summaries and accounts in one transaction', function () {
    buildCashPlanFixture();

    $outside = DB::transactionLevel();
    $levels = [];
    DB::listen(function ($query) use (&$levels) {
        if (preg_match('/from `(job_batches|account_monthly_summaries|accounts)`/', $query->sql, $match)) {
            $levels[$match[1]][] = DB::transactionLevel();
        }
    });
    $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->assertJsonStructure(['accounts']);

    expect($levels)->toHaveKeys(['job_batches', 'account_monthly_summaries', 'accounts'])
        ->and(array_unique(array_merge(...array_values($levels))))->toBe([$outside + 1]);
});

it('reads the exchange rates once, so every conversion uses the same ones', function () {
    [$accountA] = buildCashPlanFixture();
    $reads = 0;
    Event::listen([CacheHit::class, CacheMissed::class], function ($event) use (&$reads) {
        $reads += (int) str_starts_with($event->key, 'allCurrencyRatesByMonth_');
    });

    app(CashPlanService::class)->run($accountA->user, 12);

    expect($reads)->toBe(1);
});

it('follows a change of only the opening balance', function () {
    [$accountA] = buildCashPlanFixture();
    $config = $accountA->config;
    $balance = fn () => collect($this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json('accounts'))
        ->firstWhere('id', $accountA->id)['current_balance'];
    $save = fn (string $openingBalance) => $this->patchJson(route('api.v1.accounts.update', $accountA), [
        'name' => $accountA->name, 'active' => 1, 'config_type' => 'account',
        'config' => ['opening_balance' => $openingBalance, 'account_group_id' => $config->account_group_id, 'currency_id' => $config->currency_id],
    ])->assertOk();
    $opening = $config->opening_balance->getAmount();
    $before = $balance();

    $save((string) $opening->plus(250));
    expect($balance())->toEqualWithDelta($before + 250, 0.005);

    Bus::fake();
    $save((string) $opening->plus(250));
    Bus::assertNothingBatched();
});

it('includes the opening balance of a new account', function () {
    [$accountA] = buildCashPlanFixture();

    $id = $this->postJson(route('api.v1.accounts.store'), [
        'name' => 'New account', 'active' => 1, 'config_type' => 'account',
        'config' => ['opening_balance' => '300', 'account_group_id' => $accountA->config->account_group_id, 'currency_id' => $accountA->config->currency_id],
    ])->assertCreated()->json('id');

    $account = collect($this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json('accounts'))->firstWhere('id', $id);
    expect($account['current_balance'])->toEqual(300);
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
