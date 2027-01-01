<?php

use App\Jobs\CalculateAccountMonthlySummary;
use App\Models\Account;
use App\Models\AccountEntity;
use App\Models\AccountMonthlySummary;
use App\Models\Category;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetService;
use App\Services\InvestmentService;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

afterEach(fn () => Carbon::setTestNow());

/**
 * One USD account opened with 1000. Over $months complete months before March 2026 it records
 * 800 out on the 1st and 900 in on the 10th, so each month's drawdown is 800 and the monthly
 * outflow 800. The balance at the start of March is 1000 + 100 * $months.
 *
 * @return array{0: User, 1: AccountEntity}
 */
function bandFixture(int $months): array
{
    Carbon::setTestNow('2026-03-15 12:00:00');
    $user = User::factory()->create(['end_date' => '2026-09-30']);
    $usd = Currency::factory()->for($user)->fromIsoCodes(['USD'])->create(['base' => true, 'auto_update' => false]);
    Category::factory()->for($user)->create(['parent_id' => null]);
    $account = AccountEntity::factory()->for($user)
        ->for(Account::factory()->withUser($user)->state(['currency_id' => $usd->id, 'opening_balance' => 1000]), 'config')
        ->create(['name' => 'Checking', 'active' => true]);
    $payee = AccountEntity::factory()->asPayee($user)->create();

    for ($i = $months; $i >= 1; $i--) {
        $month = Carbon::parse('2026-03-01')->subMonths($i);
        foreach ([[$account->id, $payee->id, 800, 1], [$payee->id, $account->id, 900, 10]] as [$from, $to, $amount, $day]) {
            $transaction = Transaction::factory()->for($user)->withdrawal($user)->create(['date' => $month->copy()->day($day)->toDateString(), 'schedule' => false]);
            $transaction->config->update(['account_from_id' => $from, 'account_to_id' => $to, 'amount_from' => $amount, 'amount_to' => $amount]);
        }
    }

    AccountMonthlySummary::where('user_id', $user->id)->delete();
    foreach (['account_balance-fact', 'account_balance-forecast', 'account_balance-budget'] as $task) {
        (new CalculateAccountMonthlySummary($user, $task, $account))->handle(app(InvestmentService::class), app(BudgetService::class));
    }
    Sanctum::actingAs($user, ['*']);

    return [$user, $account];
}

/** What a band is entered for, as the cash plan page sends it: the account's current currency and mode */
function bandContext(AccountEntity $account): array
{
    $config = $account->config->fresh();

    return ['currency_id' => $config->currency_id, 'credit_line' => $config->isCashPlanCreditLine()];
}

it('proposes the band from the drawdown and the monthly outflow', function () {
    [, $account] = bandFixture(6);

    $plan = $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json('accounts.0');

    expect($plan['band'])->toEqual(['min' => null, 'max' => null, 'proposed_min' => 800.0, 'proposed_max' => 1600.0, 'proposal_reason' => null])
        // Balance at the start of March is 1600; no stored band, so the verdict is against the proposal
        ->and($plan['current_balance'])->toEqual(1600)
        ->and($plan['verdict']['provisional'])->toBeTrue();
});

it('lists the past months in the same shape as the forecast, and a proposal needs more history', function () {
    bandFixture(5);

    $account = $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json('accounts.0');

    expect($account['band']['proposed_min'])->toBeNull()
        ->and($account['band']['proposal_reason'])->toBe('insufficient_history')
        ->and($account['history'])->toHaveCount(5)
        ->and(array_keys($account['history'][0]))->toBe(array_keys($account['months'][0]))
        ->and($account['history'][0])->toMatchArray([
            'month' => '2025-10-01', 'recorded' => 100, 'income' => 900, 'expense' => -800, 'investment' => 0,
            'transfers' => 0, 'allocated' => 0, 'net' => 100, 'balance_end' => 1100,
        ])
        // The history leads into the current balance, which the forecast continues from
        ->and($account['history'][4]['balance_end'])->toEqual($account['current_balance'])
        ->and($account['months'][0]['balance_end'] - $account['months'][0]['net'])->toEqual($account['current_balance']);
});

it('says when the summaries predate the flow split', function () {
    [$user] = bandFixture(2);
    expect($this->getJson(route('api.v1.reports.cash-plan'))->json('run.summaries_outdated'))->toBeFalse();

    AccountMonthlySummary::where('user_id', $user->id)->update(['flow' => null]);

    expect($this->getJson(route('api.v1.reports.cash-plan'))->json('run.summaries_outdated'))->toBeTrue();
});

it('checks the verdict against a stored band', function () {
    [, $account] = bandFixture(6);

    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => 5000, 'max' => 1000.5, ...bandContext($account)])->assertUnprocessable();
    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => 100, 'max' => 1000, ...bandContext($account)])->assertOk()->assertJson(['min' => 100, 'max' => 1000]);

    $plan = $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json('accounts.0');
    $lowest = collect($plan['months'])->min('balance_end');

    expect($plan['band'])->toMatchArray(['min' => 100.0, 'max' => 1000.0, 'proposed_min' => 800.0])
        ->and($plan['verdict'])->toMatchArray(['type' => 'safe_to_invest', 'amount' => $lowest - 1000, 'provisional' => false]);

    // The low point within the band, both ends included: nothing to top up, nothing to invest
    foreach ([[$lowest - 50, $lowest], [$lowest, $lowest + 50]] as [$min, $max]) {
        $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => $min, 'max' => $max, ...bandContext($account)])->assertOk();
        $result = $this->getJson(route('api.v1.reports.cash-plan'))->json();
        expect($result['accounts'][0]['verdict'])->toMatchArray(['type' => 'within_band', 'amount' => $lowest - $min])
            ->and($result['total'])->toMatchArray(['safe_to_invest' => 0, 'gap' => 0]);
    }

    // A band above the low point is a gap
    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => $lowest + 50, 'max' => $lowest + 5000, ...bandContext($account)])->assertOk();
    $verdict = $this->getJson(route('api.v1.reports.cash-plan'))->json('accounts.0.verdict');
    expect($verdict)->toMatchArray(['type' => 'gap', 'amount' => 50.0]);

    // The deadline is the first month below the buffer, not the month of the deepest shortfall
    $buffer = $plan['months'][0]['balance_end'] + 1;
    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => $buffer, 'max' => $buffer + 5000, ...bandContext($account)])->assertOk();
    $plan = $this->getJson(route('api.v1.reports.cash-plan'))->json('accounts.0');
    expect($plan['verdict']['first_month'])->toBe($plan['months'][0]['month'])
        ->and($plan['verdict']['first_amount'])->toEqual(1)
        ->and($plan['verdict']['amount'])->toBeGreaterThanOrEqual(1.0);
});

it('gives each forecast month only what it adds to the top-ups or investments of the months before it', function () {
    [$user, $account] = bandFixture(12);
    // The balance is 2200 at the start of March; then 1200 out in April and 500 in in May
    $payee = AccountEntity::factory()->asPayee($user)->create();
    foreach ([[$account->id, $payee->id, 1200, '2026-04-10'], [$payee->id, $account->id, 500, '2026-05-10']] as [$from, $to, $amount, $date]) {
        $transaction = Transaction::factory()->for($user)->withdrawal($user)->create(['date' => $date, 'schedule' => false]);
        $transaction->config->update(['account_from_id' => $from, 'account_to_id' => $to, 'amount_from' => $amount, 'amount_to' => $amount]);
    }
    (new CalculateAccountMonthlySummary($user, 'account_balance-fact', $account))->handle(app(InvestmentService::class), app(BudgetService::class));

    $run = function (int $min, int $max) use ($account) {
        $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => $min, 'max' => $max, ...bandContext($account)])->assertOk();

        return $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json('accounts.0');
    };

    // Month-end balances: 2200, 1000, 1500. March can't invest what April needs
    $plan = $run(100, 800);
    expect(array_column(array_slice($plan['months'], 0, 3), 'balance_end'))->toEqual([2200, 1000, 1500])
        ->and(array_slice(array_values($plan['verdict']['gap_or_invest']), 0, 3))->toEqual([200, 0, 500])
        // Nothing is offered twice: the rest of the horizon adds nothing
        ->and(array_sum($plan['verdict']['gap_or_invest']))->toEqual(700)
        ->and($plan['verdict'])->toMatchArray(['type' => 'safe_to_invest', 'amount' => 200]);

    // Below the buffer in April only, above the maximum again from May
    $plan = $run(1100, 1400);
    expect(array_slice(array_values($plan['verdict']['gap_or_invest']), 0, 3))->toEqual([0, -100, 100])
        ->and(array_keys($plan['verdict']['gap_or_invest']))->toBe(array_column($plan['months'], 'month'))
        ->and($plan['verdict'])->toMatchArray(['type' => 'gap', 'amount' => 100]);

    // Below the buffer all along: April needs only the part March's top-up doesn't cover, May nothing
    $plan = $run(2300, 3000);
    expect(array_slice(array_values($plan['verdict']['gap_or_invest']), 0, 3))->toEqual([-100, -1200, 0])
        ->and($plan['verdict'])->toMatchArray(['type' => 'gap', 'first_amount' => 100, 'amount' => 1300])
        ->and(array_sum($plan['verdict']['gap_or_invest']))->toEqual(-1300);
});

it('proposes a more conservative band, optionally rounded up, and rejects an unknown estimate', function () {
    bandFixture(12);

    $band = fn (string $bias) => $this->getJson(route('api.v1.reports.cash-plan', ['bias' => $bias]))->assertOk()->json('accounts.0.band');
    $neutral = $band('neutral');
    $conservative = $band('conservative');
    $rounded = $band('conservative_rounded');

    expect($conservative['proposed_min'])->toBeGreaterThanOrEqual($neutral['proposed_min'])
        ->and($conservative['proposed_max'])->toBeGreaterThanOrEqual($neutral['proposed_max'])
        ->and($rounded['proposed_min'])->toBeGreaterThanOrEqual($conservative['proposed_min'])
        ->and($rounded['proposed_max'])->toBeGreaterThanOrEqual($conservative['proposed_max'])
        ->and($rounded['proposed_max'])->toBeGreaterThanOrEqual($rounded['proposed_min'])
        // two significant digits: no more than two non-zero leading digits
        ->and((string) (int) $rounded['proposed_max'])->toMatch('/^\d{1,2}0*$/');

    $this->getJson(route('api.v1.reports.cash-plan', ['bias' => 'bold']))->assertUnprocessable();
});

it('does not count a shortfall against a proposed buffer in the total, except the part below zero', function () {
    [$user, $account] = bandFixture(6);
    $payee = AccountEntity::factory()->asPayee($user)->create();
    $spend = function (int $amount) use ($user, $account, $payee) {
        $transaction = Transaction::factory()->for($user)->withdrawal($user)->create(['date' => '2026-03-05', 'schedule' => false]);
        $transaction->config->update(['account_from_id' => $account->id, 'account_to_id' => $payee->id, 'amount_from' => $amount, 'amount_to' => $amount]);
        AccountMonthlySummary::where('user_id', $user->id)->delete();
        foreach (['account_balance-fact', 'account_balance-forecast', 'account_balance-budget'] as $task) {
            (new CalculateAccountMonthlySummary($user, $task, $account))->handle(app(InvestmentService::class), app(BudgetService::class));
        }

        return $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json();
    };

    // 1600 - 1000 = 600: below the proposed buffer of 800, but positive
    $plan = $spend(1000);
    expect($plan['accounts'][0]['verdict'])->toMatchArray(['type' => 'gap', 'amount' => 200.0, 'buffer' => 800.0, 'below_zero_month' => null, 'provisional' => true])
        ->and($plan['total']['gap'])->toEqual(0);

    // A further 900 takes it to -300: only the part below zero counts
    $plan = $spend(900);
    expect($plan['accounts'][0]['verdict']['below_zero_month'])->toBe('2026-03-01')
        ->and($plan['total']['gap'])->toEqual(300);

    // With a stored band the whole shortfall counts
    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => 800, 'max' => 2000, ...bandContext($account)])->assertOk();
    expect($this->getJson(route('api.v1.reports.cash-plan'))->json('total.gap'))->toEqual(1100);
});

it('validates and clears the band', function () {
    [, $account] = bandFixture(1);
    $url = route('api.v1.accounts.cash-band', $account);

    $this->patchJson($url, ['min' => 10, 'max' => 5, ...bandContext($account)])->assertUnprocessable()->assertJsonValidationErrors('min');
    $this->patchJson($url, ['min' => -1, 'max' => 5, ...bandContext($account)])->assertUnprocessable()->assertJsonValidationErrors('min');
    $this->patchJson($url, ['min' => 10, 'max' => null, ...bandContext($account)])->assertUnprocessable();
    $this->patchJson($url, ['min' => 1, ...bandContext($account)])->assertUnprocessable();

    $this->patchJson($url, ['min' => 10, 'max' => 50, ...bandContext($account)])->assertOk();
    expect($account->config->fresh()->cash_band_max->getAmount()->toFloat())->toBe(50.0);

    $this->patchJson($url, ['min' => null, 'max' => null, ...bandContext($account)])->assertOk()->assertJson(['min' => null, 'max' => null]);
    expect($account->config->fresh()->cash_band_min)->toBeNull();
});

it('refuses someone else\'s account and non-accounts', function () {
    [, $account] = bandFixture(1);
    $other = User::factory()->create();
    Sanctum::actingAs($other, ['*']);

    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => 1, 'max' => 2, ...bandContext($account)])->assertForbidden();

    $payee = AccountEntity::factory()->asPayee($other)->create();
    $this->patchJson(route('api.v1.accounts.cash-band', $payee), ['min' => 1, 'max' => 2, 'currency_id' => 1, 'credit_line' => false])->assertStatus(400);
});

/**
 * A USD credit line at 0 at the start of March 2026. In each of the 12 complete months before,
 * it goes into debt by $debts[$i] on the 1st and is paid back on the 20th, so each month's
 * deepest debt is $debts[$i].
 *
 * @param int[] $debts
 * @return array{0: User, 1: AccountEntity, 2: Closure(int): void}
 */
function creditLineFixture(array $debts): array
{
    Carbon::setTestNow('2026-03-15 12:00:00');
    $user = User::factory()->create(['end_date' => '2026-09-30']);
    $usd = Currency::factory()->for($user)->fromIsoCodes(['USD'])->create(['base' => true, 'auto_update' => false]);
    Category::factory()->for($user)->create(['parent_id' => null]);
    $account = AccountEntity::factory()->for($user)
        ->for(Account::factory()->withUser($user)->state(['currency_id' => $usd->id, 'opening_balance' => 0, 'cash_plan_credit_line' => true]), 'config')
        ->create(['name' => 'Card', 'active' => true]);
    $payee = AccountEntity::factory()->asPayee($user)->create();

    $record = function (AccountEntity $from, AccountEntity $to, int $amount, string $date) use ($user): void {
        $transaction = Transaction::factory()->for($user)->withdrawal($user)->create(['date' => $date, 'schedule' => false]);
        $transaction->config->update(['account_from_id' => $from->id, 'account_to_id' => $to->id, 'amount_from' => $amount, 'amount_to' => $amount]);
    };
    $rebuild = function () use ($user, $account): void {
        AccountMonthlySummary::where('user_id', $user->id)->delete();
        foreach (['account_balance-fact', 'account_balance-forecast', 'account_balance-budget'] as $task) {
            (new CalculateAccountMonthlySummary($user, $task, $account))->handle(app(InvestmentService::class), app(BudgetService::class));
        }
    };

    foreach (array_values($debts) as $i => $debt) {
        $month = Carbon::parse('2026-03-01')->subMonths(count($debts) - $i);
        $record($account, $payee, $debt, $month->copy()->day(1)->toDateString());
        $record($payee, $account, $debt, $month->copy()->day(20)->toDateString());
    }
    $rebuild();
    Sanctum::actingAs($user, ['*']);

    // Spends from the credit line this month and rebuilds the summaries
    $spend = function (int $amount) use ($record, $account, $payee, $rebuild): void {
        $record($account, $payee, $amount, '2026-03-05');
        $rebuild();
    };

    return [$user, $account, $spend];
}

it('clears the stored band whenever a cash plan flag changes, on every write path', function () {
    [$user, $account] = bandFixture(1);
    $band = fn () => [$account->config->fresh()->cash_band_min?->getAmount()->toFloat(), $account->config->fresh()->cash_band_max?->getAmount()->toFloat()];
    $saveForm = fn (array $flags) => $this->actingAs($user, 'web')->patchJson(route('api.v1.accounts.update', $account), [
        'name' => $account->name,
        'active' => 1,
        'config_type' => 'account',
        'config' => [
            'opening_balance' => 1000,
            'account_group_id' => $account->config->account_group_id,
            'currency_id' => $account->config->currency_id,
            ...$flags,
        ],
    ])->assertOk();

    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => 10, 'max' => 50, ...bandContext($account)])->assertOk();

    // Saving the form with the same flags keeps the band
    $saveForm(['cash_plan_included' => '1', 'cash_plan_credit_line' => '0']);
    expect($band())->toBe([10.0, 50.0]);

    // Turning the account into a credit line clears it
    $saveForm(['cash_plan_included' => '1', 'cash_plan_credit_line' => '1']);
    expect($band())->toBe([null, null])
        ->and($account->config->fresh()->isCashPlanCreditLine())->toBeTrue();

    // So does a direct model update of the other flag
    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => -500, 'max' => 0, ...bandContext($account)])->assertOk();
    $account->config->fresh()->update(['cash_plan_included' => false]);
    expect($band())->toBe([null, null]);
});

it('exposes the flags in the accounts API as booleans', function () {
    [, $account] = bandFixture(1);

    $config = $this->getJson(route('api.v1.accounts.show', ['accountEntity' => $account->id]))->assertOk()->json('config');

    expect($config['cash_plan_included'])->toBeTrue()
        ->and($config['cash_plan_credit_line'])->toBeFalse();
});

it('validates the band by how the cash plan treats the account', function () {
    [, $account] = bandFixture(1);
    $url = route('api.v1.accounts.cash-band', $account);
    $flags = fn (bool $included, bool $creditLine) => Account::whereKey($account->config_id)
        ->update(['cash_plan_included' => $included, 'cash_plan_credit_line' => $creditLine]);

    // Credit line: min ≤ max = 0
    $flags(true, true);
    $this->patchJson($url, ['min' => 10, 'max' => 50, ...bandContext($account)])->assertUnprocessable()->assertJsonValidationErrors(['min', 'max']);
    $this->patchJson($url, ['min' => -500, 'max' => 10, ...bandContext($account)])->assertUnprocessable()->assertJsonValidationErrors('max');
    $this->patchJson($url, ['min' => -500, ...bandContext($account)])->assertUnprocessable();
    $this->patchJson($url, ['min' => -500, 'max' => 0, ...bandContext($account)])->assertOk()->assertJson(['min' => -500, 'max' => 0]);

    // Not included: only clearing, whatever the credit-line flag says
    foreach ([false, true] as $creditLine) {
        $flags(false, $creditLine);
        $this->patchJson($url, ['min' => 10, 'max' => 50, ...bandContext($account)])->assertUnprocessable()->assertJsonValidationErrors(['min', 'max']);
        $this->patchJson($url, ['min' => -10, 'max' => 0, ...bandContext($account)])->assertUnprocessable()->assertJsonValidationErrors(['min', 'max']);
        $this->patchJson($url, ['min' => null, 'max' => null, ...bandContext($account)])->assertOk();
    }

    // Normal: 0 ≤ min ≤ max
    $flags(true, false);
    $this->patchJson($url, ['min' => -500, 'max' => 0, ...bandContext($account)])->assertUnprocessable()->assertJsonValidationErrors('min');
    $this->patchJson($url, ['min' => 0, 'max' => 0, ...bandContext($account)])->assertOk();
});

it('proposes a credit limit from the deepest monthly debt, for each estimate', function () {
    // 133 … 1233: P90 (nearest rank, 11th of 12) is 1133, the worst month 1233
    creditLineFixture(array_map(fn (int $i) => 100 * $i + 33, range(1, 12)));

    $band = fn (string $bias) => $this->getJson(route('api.v1.reports.cash-plan', ['bias' => $bias]))->assertOk()->json('accounts.0.band');

    expect($band('neutral'))->toMatchArray(['proposed_min' => -1133.0, 'proposed_max' => 0.0, 'proposal_reason' => null])
        ->and($band('conservative'))->toMatchArray(['proposed_min' => -1233.0, 'proposed_max' => 0.0])
        ->and($band('conservative_rounded'))->toMatchArray(['proposed_min' => -1300.0, 'proposed_max' => 0.0]);
});

it('needs the usual history for a credit limit proposal', function () {
    creditLineFixture([100, 200, 300, 400, 500]);

    expect($this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json('accounts.0.band'))
        ->toMatchArray(['proposed_min' => null, 'proposed_max' => null, 'proposal_reason' => 'insufficient_history']);
});

it('gives a credit line a within-limit or over-limit verdict, and counts only a stored limit in the totals', function () {
    [, $account, $spend] = creditLineFixture(array_fill(0, 12, 1000));
    $plan = fn () => $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json();

    // The balance stays at 0: within the stored limit, with all of it as headroom
    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => -1200, 'max' => 0, ...bandContext($account)])->assertOk();
    $result = $plan();
    expect($result['accounts'][0]['plan'])->toBe(['included' => true, 'credit_line' => true])
        ->and($result['accounts'][0]['band'])->toMatchArray(['min' => -1200.0, 'max' => 0.0, 'proposed_min' => -1000.0])
        ->and($result['accounts'][0]['verdict'])->toMatchArray(['type' => 'within_limit', 'amount' => 1200.0, 'buffer' => -1200.0, 'provisional' => false])
        ->and($result['total'])->toMatchArray(['safe_to_invest' => 0, 'gap' => 0]);

    // 1500 spent this month: 300 over the stored limit, counted in the total
    $spend(1500);
    $result = $plan();
    expect($result['accounts'][0]['verdict'])->toMatchArray([
        'type' => 'gap', 'amount' => 300.0, 'buffer' => -1200.0, 'first_month' => '2026-03-01', 'provisional' => false,
    ])->and($result['accounts'][0]['verdict']['gap_or_invest']['2026-03-01'])->toEqual(-300)
        ->and($result['total'])->toMatchArray(['safe_to_invest' => 0, 'gap' => 300]);

    // Against the proposed limit (1000) it is 500 over, but a proposal counts nothing
    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => null, 'max' => null, ...bandContext($account)])->assertOk();
    $result = $plan();
    expect($result['accounts'][0]['verdict'])->toMatchArray(['type' => 'gap', 'amount' => 500.0, 'buffer' => -1000.0, 'provisional' => true])
        ->and($result['total'])->toMatchArray(['safe_to_invest' => 0, 'gap' => 0]);
});

it('rejects a band that does not fit the column, instead of failing in the database', function () {
    [, $account] = bandFixture(1);
    $url = route('api.v1.accounts.cash-band', $account);

    $this->patchJson($url, ['min' => 0, 'max' => str_repeat('9', 21), ...bandContext($account)])->assertUnprocessable()->assertJsonValidationErrors('max');
    $this->patchJson($url, ['min' => 0, 'max' => str_repeat('9', 20), ...bandContext($account)])->assertOk();

    $account->config->fresh()->update(['cash_plan_credit_line' => true]);
    $this->patchJson($url, ['min' => '-' . str_repeat('9', 21), 'max' => 0, ...bandContext($account)])->assertUnprocessable()->assertJsonValidationErrors('min');
    $this->patchJson($url, ['min' => '-' . str_repeat('9', 20), 'max' => 0, ...bandContext($account)])->assertOk();
});

it('clears the band when the account changes currency, and limits the opening balance to its column', function () {
    [$user, $account] = bandFixture(1);
    $eur = Currency::factory()->for($user)->fromIsoCodes(['EUR'])->create(['base' => null, 'auto_update' => false]);
    $save = fn (int $currencyId, string $openingBalance = '1000') => $this->actingAs($user, 'web')
        ->patchJson(route('api.v1.accounts.update', $account), [
            'name' => $account->name, 'active' => 1, 'config_type' => 'account',
            'config' => ['opening_balance' => $openingBalance, 'account_group_id' => $account->config->account_group_id, 'currency_id' => $currencyId],
        ]);
    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => 100, 'max' => 1000, ...bandContext($account)])->assertOk();

    $save($account->config->currency_id)->assertOk();
    expect($account->config->fresh()->cash_band_max)->not->toBeNull();

    $save($eur->id)->assertOk();
    expect($account->config->fresh()->currency_id)->toBe($eur->id)
        ->and($account->config->fresh()->cash_band_min)->toBeNull()
        ->and($account->config->fresh()->cash_band_max)->toBeNull();

    $save($eur->id, str_repeat('9', 21))->assertUnprocessable()->assertJsonValidationErrors('config.opening_balance');
});

it('rejects an empty array as a band value, also for an account that is not reviewed', function (bool $included) {
    [, $account] = bandFixture(1);
    $account->config->update(['cash_plan_included' => $included]);

    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => [], 'max' => [], ...bandContext($account)])
        ->assertUnprocessable()->assertJsonValidationErrors(['min', 'max']);
})->with(['reviewed' => true, 'not reviewed' => false]);

it('refuses a band entered for another currency or mode, but always lets it be cleared', function () {
    [$user, $account] = bandFixture(1);
    $url = route('api.v1.accounts.cash-band', $account);
    $normal = ['min' => 100, 'max' => 1000, ...bandContext($account)];

    // The page must say what the band is for
    $this->patchJson($url, ['min' => 100, 'max' => 1000])->assertUnprocessable()->assertJsonValidationErrors(['currency_id', 'credit_line']);

    $eur = Currency::factory()->for($user)->fromIsoCodes(['EUR'])->create(['base' => null, 'auto_update' => false]);
    $account->config->fresh()->update(['currency_id' => $eur->id]);
    $this->patchJson($url, $normal)->assertConflict();

    $normal['currency_id'] = $eur->id;
    $account->config->fresh()->update(['cash_plan_credit_line' => true]);
    $this->patchJson($url, $normal)->assertConflict();
    expect($account->config->fresh()->cash_band_min)->toBeNull();

    $this->patchJson($url, ['min' => null, 'max' => null])->assertOk();
});

it('clears a band stored after the account was loaded for a currency change', function () {
    [$user, $account] = bandFixture(1);
    $eur = Currency::factory()->for($user)->fromIsoCodes(['EUR'])->create(['base' => null, 'auto_update' => false]);
    $loadedByEditor = $account->config->fresh();

    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => 100, 'max' => 1000, ...bandContext($account)])->assertOk();
    $loadedByEditor->update(['currency_id' => $eur->id]);

    expect($account->config->fresh()->cash_band_min)->toBeNull()
        ->and($account->config->fresh()->cash_band_max)->toBeNull();
});

it('adds the stored band to the cash flow report of one account, in the base currency', function () {
    [$user, $account] = bandFixture(1);
    $band = fn (array $query) => $this->getJson(route('api.v1.reports.cashflow', $query))->assertOk()->json('band');

    expect($band(['accountEntity' => $account->id]))->toBeNull();

    $account->config->update(['cash_band_min' => 0, 'cash_band_max' => 1500]);
    expect($band(['accountEntity' => $account->id]))->toEqual(['min' => 0, 'max' => 1500])
        ->and($band([]))->toBeNull();

    $eur = Currency::factory()->for($user)->fromIsoCodes(['EUR'])->create(['base' => null, 'auto_update' => false]);
    foreach (['2026-01-10' => 3, '2026-03-10' => 2] as $date => $rate) {
        CurrencyRate::factory()->betweenCurrencies($eur, $user->currencies()->where('base', true)->firstOrFail())
            ->create(['date' => $date, 'rate' => $rate]);
    }
    $account->config->fresh()->update(['currency_id' => $eur->id]);
    $account->config->fresh()->update(['cash_band_min' => 100, 'cash_band_max' => 500]);
    expect($band(['accountEntity' => $account->id]))->toEqual(['min' => 200, 'max' => 1000]);

    // Someone else's account gives no band
    $other = User::factory()->create();
    Currency::factory()->for($other)->fromIsoCodes(['USD'])->create(['base' => true]);
    Sanctum::actingAs($other, ['*']);
    expect($band(['accountEntity' => $account->id]))->toBeNull();
});
