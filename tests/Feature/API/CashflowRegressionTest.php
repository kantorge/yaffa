<?php

use App\Models\AccountEntity;
use App\Models\AccountMonthlySummary;
use App\Models\Currency;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

require_once __DIR__ . '/../../Fixtures/cashflowFixture.php';

/**
 * Pins the cash flow response across the cash plan phase 1 refactor (CashflowService extraction
 * and the per-flow summary rows). The golden files were recorded from the pre-refactor code.
 * Set UPDATE_CASHFLOW_GOLDEN=1 to re-record them deliberately.
 */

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

it('splits forecast and budget rows by flow, and recorded rows too except the opening balance', function () {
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
        // Recorded months: one row per flow; the opening balance and investment values have none
        ->and($flows($accountA, 'fact'))->toBe([])
        ->and(AccountMonthlySummary::whereNull('flow')->where('data_type', 'fact')->where('transaction_type', 'account_balance')->count())->toBe(2)
        ->and(AccountMonthlySummary::whereNotNull('flow')->where('transaction_type', 'investment_value')->exists())->toBeFalse();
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
