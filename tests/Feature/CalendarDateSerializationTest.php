<?php

use App\Http\View\Composers\JavaScriptVariablesComposer;
use App\Models\AccountMonthlySummary;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Transaction;
use App\Models\User;
use Laracasts\Utilities\JavaScript\JavaScriptFacade;
use Laravel\Sanctum\Sanctum;

/**
 * Calendar dates (DATE columns) are midnight in the app timezone. In JSON they must keep that
 * calendar date: the frontend reads only the date part (parseIsoDate()). Converting them to UTC
 * moved them to the previous day in every timezone ahead of UTC.
 */
function useAppTimezone(string $timezone): void
{
    config(['app.timezone' => $timezone]);
    date_default_timezone_set($timezone);
}

afterEach(fn () => useAppTimezone('UTC'));

it('keeps the calendar date of date-only attributes in JSON', function () {
    useAppTimezone('Europe/Budapest');
    $user = User::factory()->create(['start_date' => '2024-01-01', 'end_date' => '2030-01-01']);
    Currency::factory()->for($user)->create(['base' => true]);
    $transaction = Transaction::factory()->withdrawal_schedule($user)->create(['date' => '2024-01-01']);
    $transaction->transactionSchedule->update(['start_date' => '2024-01-01', 'next_date' => '2024-02-01', 'end_date' => '2024-12-01']);
    $budget = Budget::factory()->create([
        'user_id' => $user->id,
        'start_date' => '2024-01-01',
        'frequency' => 'MONTHLY',
        'interval' => 1,
        'end_date' => '2024-12-01',
        'count' => null,
    ]);
    $summary = AccountMonthlySummary::create([
        'date' => '2024-01-01',
        'user_id' => $user->id,
        'account_entity_id' => null,
        'transaction_type' => 'account_balance',
        'data_type' => 'fact',
        'amount' => 1,
    ]);

    $json = fn ($model) => json_decode(json_encode($model->fresh()), true);
    $schedule = $json($transaction->transactionSchedule);

    expect($json($transaction)['date'])->toStartWith('2024-01-01T00:00:00')
        ->and($schedule['start_date'])->toStartWith('2024-01-01T')
        ->and($schedule['next_date'])->toStartWith('2024-02-01T')
        // Virtual, decomposed from the RRULE
        ->and($schedule['end_date'])->toStartWith('2024-12-01T')
        ->and($json($budget)['start_date'])->toStartWith('2024-01-01T')
        ->and($json($budget)['end_date'])->toStartWith('2024-12-01T')
        ->and($json($summary)['date'])->toStartWith('2024-01-01T')
        ->and($json($user)['start_date'])->toStartWith('2024-01-01T')
        // Still the same moment, so an ISO 8601 parser gets the same instant as before
        ->and(Carbon\Carbon::parse($json($transaction)['date'])->eq(Carbon\Carbon::parse('2024-01-01', 'Europe/Budapest')))->toBeTrue();
});

it('keeps the calendar dates of the budget chart and of schedule occurrences', function () {
    useAppTimezone('Asia/Seoul');
    $user = User::factory()->create(['end_date' => '2024-03-31']);
    Currency::factory()->for($user)->create(['base' => true]);
    $category = Category::factory()->for($user)->create();
    Budget::factory()->create([
        'user_id' => $user->id,
        'category_id' => $category->id,
        'account_id' => null,
        'start_date' => '2024-01-01',
        'frequency' => 'MONTHLY',
        'interval' => 1,
        'count' => 3,
        'end_date' => null,
    ]);
    Sanctum::actingAs($user, ['*']);

    $chartData = $this->getJson(route('api.v1.reports.budget-chart', ['categories' => [$category->id]]))
        ->assertOk()
        ->json('chartData');

    expect(array_map(fn ($row) => mb_substr($row['period'], 0, 10), $chartData))
        ->toBe(['2024-01-01', '2024-02-01', '2024-03-01'])
        ->and($chartData[0]['budgetBreakdown'][0]['transaction_schedule']['start_date'])->toStartWith('2024-01-01T');

    $schedule = Transaction::factory()->withdrawal_schedule($user)->create();
    $schedule->transactionSchedule->update(['start_date' => '2024-01-01', 'next_date' => '2024-01-01', 'frequency' => 'MONTHLY', 'interval' => 1, 'count' => 1]);
    $instance = $schedule->fresh()->scheduleInstances()->first();

    expect($instance->toArray()['date'])->toStartWith('2024-01-01T');
});

it('keeps the calendar dates of the user settings passed to the page', function () {
    useAppTimezone('Europe/Budapest');
    $user = User::factory()->create(['start_date' => '2024-01-01']);
    Currency::factory()->for($user)->create(['base' => true]);
    $this->actingAs($user);

    JavaScriptFacade::shouldReceive('put')->once()->withArgs(function (array $payload): bool {
        $settings = json_decode(json_encode($payload), true)['YAFFA']['userSettings'];

        return str_starts_with($settings['start_date'], '2024-01-01T');
    });

    (new JavaScriptVariablesComposer())->compose();
});

it('serializes dates exactly as before when the app timezone is UTC', function () {
    $user = User::factory()->create();
    $transaction = Transaction::factory()->withdrawal($user)->create(['date' => '2024-01-01']);

    expect(json_decode(json_encode($transaction->fresh()), true)['date'])->toBe('2024-01-01T00:00:00.000000Z')
        ->and(json_encode(['period' => Illuminate\Support\Carbon::parse('2024-01-01')]))->toBe('{"period":"2024-01-01T00:00:00.000000Z"}');
});
