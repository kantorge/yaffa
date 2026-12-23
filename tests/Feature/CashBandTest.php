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

it('gives no proposal with too little history', function () {
    bandFixture(5);

    $band = $this->getJson(route('api.v1.reports.cash-plan'))->assertOk()->json('accounts.0.band');

    expect($band['proposed_min'])->toBeNull()->and($band['proposal_reason'])->toBe('insufficient_history');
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
