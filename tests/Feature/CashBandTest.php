<?php

use App\Jobs\CalculateAccountMonthlySummary;
use App\Models\Account;
use App\Models\AccountEntity;
use App\Models\AccountMonthlySummary;
use App\Models\Category;
use App\Models\Currency;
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

it('proposes the band from the drawdown and the monthly outflow', function () {
    [, $account] = bandFixture(6);

    $plan = $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json('accounts.0');

    expect($plan['band'])->toEqual(['min' => null, 'max' => null, 'proposed_min' => 800.0, 'proposed_max' => 1600.0, 'outdated' => false, 'proposal_reason' => null])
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

it('checks the verdict against a stored band and flags idle money and an outdated band', function () {
    [, $account] = bandFixture(6);

    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => 5000, 'max' => 1000.5])->assertUnprocessable();
    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => 100, 'max' => 1000])->assertOk()->assertJson(['min' => 100, 'max' => 1000]);

    $plan = $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json('accounts.0');
    $lowest = collect($plan['months'])->min('balance_end');

    expect($plan['band'])->toMatchArray(['min' => 100.0, 'max' => 1000.0, 'proposed_min' => 800.0, 'outdated' => true])
        ->and($plan['verdict'])->toMatchArray(['type' => 'safe_to_invest', 'amount' => $lowest - 100, 'idle' => true, 'provisional' => false]);

    // A band above the low point is a gap
    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => $lowest + 50, 'max' => $lowest + 5000])->assertOk();
    $verdict = $this->getJson(route('api.v1.reports.cash-plan'))->json('accounts.0.verdict');
    expect($verdict)->toMatchArray(['type' => 'gap', 'amount' => 50.0, 'idle' => false]);

    // The deadline is the first month below the buffer, not the month of the deepest shortfall
    $buffer = $plan['months'][0]['balance_end'] + 1;
    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => $buffer, 'max' => $buffer + 5000])->assertOk();
    $plan = $this->getJson(route('api.v1.reports.cash-plan'))->json('accounts.0');
    expect($plan['verdict']['first_month'])->toBe($plan['months'][0]['month'])
        ->and($plan['verdict']['first_amount'])->toEqual(1)
        ->and($plan['verdict']['amount'])->toBeGreaterThanOrEqual(1.0);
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
    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => 800, 'max' => 2000])->assertOk();
    expect($this->getJson(route('api.v1.reports.cash-plan'))->json('total.gap'))->toEqual(1100);
});

it('validates and clears the band', function () {
    [, $account] = bandFixture(1);
    $url = route('api.v1.accounts.cash-band', $account);

    $this->patchJson($url, ['min' => 10, 'max' => 5])->assertUnprocessable()->assertJsonValidationErrors('min');
    $this->patchJson($url, ['min' => -1, 'max' => 5])->assertUnprocessable()->assertJsonValidationErrors('min');
    $this->patchJson($url, ['min' => 10, 'max' => null])->assertUnprocessable();
    $this->patchJson($url, ['min' => 1])->assertUnprocessable();

    $this->patchJson($url, ['min' => 10, 'max' => 50])->assertOk();
    expect($account->config->fresh()->cash_band_max->getAmount()->toFloat())->toBe(50.0);

    $this->patchJson($url, ['min' => null, 'max' => null])->assertOk()->assertJson(['min' => null, 'max' => null]);
    expect($account->config->fresh()->cash_band_min)->toBeNull();
});

it('refuses someone else\'s account and non-accounts', function () {
    [, $account] = bandFixture(1);
    $other = User::factory()->create();
    Sanctum::actingAs($other, ['*']);

    $this->patchJson(route('api.v1.accounts.cash-band', $account), ['min' => 1, 'max' => 2])->assertForbidden();

    $payee = AccountEntity::factory()->asPayee($other)->create();
    $this->patchJson(route('api.v1.accounts.cash-band', $payee), ['min' => 1, 'max' => 2])->assertStatus(400);
});
