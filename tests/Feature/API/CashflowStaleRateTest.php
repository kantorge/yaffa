<?php

use App\Models\Account;
use App\Models\AccountEntity;
use App\Models\AccountMonthlySummary;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Carbon::setTestNow('2026-06-15 12:00:00');

    $this->user = User::factory()->create();
    $this->base = Currency::factory()->for($this->user)->fromIsoCodes(['USD'])->create(['base' => true]);
    $this->foreign = Currency::factory()->for($this->user)->fromIsoCodes(['EUR'])->create(['base' => null]);
    Sanctum::actingAs($this->user, ['*']);
});

afterEach(fn () => Carbon::setTestNow());

/** The response for one recorded balance of 100 in April 2026, in the given currency. */
function cashflowForApril(Currency $currency): array
{
    $user = test()->user;
    $account = AccountEntity::factory()
        ->for($user)
        ->for(Account::factory()->withUser($user)->create(['currency_id' => $currency->id, 'opening_balance' => 0]), 'config')
        ->create();

    AccountMonthlySummary::create([
        'date' => '2026-04-01',
        'user_id' => $user->id,
        'account_entity_id' => $account->id,
        'transaction_type' => 'account_balance',
        'data_type' => 'fact',
        'amount' => 100,
    ]);

    return test()->getJson(route('api.v1.reports.cashflow'))->assertOk()->assertJsonCount(1, 'debug')->json();
}

it('flags a rate as stale only when it is more than a month older than the data', function (string $rateDate, string $sourceMonth, array $flags) {
    CurrencyRate::factory()->betweenCurrencies($this->foreign, $this->base)->create(['date' => $rateDate, 'rate' => 2]);

    $json = cashflowForApril($this->foreign);

    expect($json['debug'][0]['rate_source_month'])->toBe($sourceMonth)
        ->and($json['debug'][0]['flags'])->toBe($flags)
        // The rate is applied the same way, flagged or not
        ->and((float) $json['debug'][0]['exchange_rate'])->toBe(2.0)
        ->and((float) $json['chartData'][0]['account_balance'])->toBe(200.0);
})->with([
    'a year before' => ['2025-04-10', '2025-04-01', ['stale_rate']],
    'two months before' => ['2026-02-28', '2026-02-01', ['stale_rate']],
    'one month before' => ['2026-03-01', '2026-03-01', []],
    'same month' => ['2026-04-20', '2026-04-01', []],
    'later than the data (fallback)' => ['2026-06-10', '2026-06-01', []],
]);

it('does not flag the base currency as stale', function () {
    expect(cashflowForApril($this->base)['debug'][0]['flags'])->toBe([]);
});

it('flags a currency without rates as missing, not stale', function () {
    expect(cashflowForApril($this->foreign)['debug'][0]['flags'])->toBe(['missing_rate']);
});
