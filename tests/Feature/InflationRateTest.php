<?php

use App\Jobs\GetCurrencyRates as GetCurrencyRatesJob;
use App\Models\Currency;
use App\Models\InflationRate;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

it('shows the page to a logged in user only', function () {
    $this->get(route('inflation-rates.index'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())
        ->get(route('inflation-rates.index'))
        ->assertOk()
        ->assertViewIs('inflation-rates.index');
});

it('lists only the rates of the authenticated user, newest first, as decimal strings', function () {
    $user = User::factory()->create();
    InflationRate::factory()->for($user)->create(['year' => 2022, 'rate' => 14.5]);
    InflationRate::factory()->for($user)->create(['year' => 2023, 'rate' => 17.6]);
    InflationRate::factory()->create(['year' => 2024]);
    Sanctum::actingAs($user, ['*']);

    $response = $this->getJson(route('api.v1.inflation-rates.index'))->assertOk()->assertJsonCount(2);

    expect($response->json('0.year'))->toBe(2023)
        ->and($response->json('0.rate'))->toBe('17.60')
        ->and($response->json('1.rate'))->toBe('14.50');
});

it('forbids changing the rate of another user', function () {
    $foreign = InflationRate::factory()->create(['year' => 2022, 'rate' => 5]);
    Sanctum::actingAs(User::factory()->create(), ['*']);

    $this->patchJson(route('api.v1.inflation-rates.update', $foreign), ['year' => 2022, 'rate' => 1])->assertForbidden();
    $this->deleteJson(route('api.v1.inflation-rates.destroy', $foreign))->assertForbidden();

    expect((string) $foreign->refresh()->rate)->toBe('5.00');
});

it('creates, updates and deletes a rate', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user, ['*']);

    $id = $this->postJson(route('api.v1.inflation-rates.store'), ['year' => 2023, 'rate' => 17.6])
        ->assertCreated()
        ->assertJsonPath('rate', '17.60')
        ->json('id');

    expect(InflationRate::find($id)->user_id)->toBe($user->id);

    // Deflation, without changing the year
    $this->patchJson(route('api.v1.inflation-rates.update', $id), ['year' => 2023, 'rate' => -0.25])
        ->assertOk()
        ->assertJsonPath('year', 2023)
        ->assertJsonPath('rate', '-0.25');

    $this->deleteJson(route('api.v1.inflation-rates.destroy', $id))->assertOk();
    expect(InflationRate::find($id))->toBeNull();
});

it('accepts one rate per year for each user', function () {
    $user = User::factory()->create();
    InflationRate::factory()->for($user)->create(['year' => 2022]);
    $other = InflationRate::factory()->for($user)->create(['year' => 2021]);
    InflationRate::factory()->create(['year' => 2023]);
    Sanctum::actingAs($user, ['*']);

    $this->postJson(route('api.v1.inflation-rates.store'), ['year' => 2022, 'rate' => 1])
        ->assertJsonValidationErrors(['year']);
    $this->patchJson(route('api.v1.inflation-rates.update', $other), ['year' => 2022, 'rate' => 1])
        ->assertJsonValidationErrors(['year']);

    // Recorded by someone else only
    $this->postJson(route('api.v1.inflation-rates.store'), ['year' => 2023, 'rate' => 1])->assertCreated();
});

it('rejects invalid values', function (array $override, string $field) {
    Sanctum::actingAs(User::factory()->create(), ['*']);

    $this->postJson(route('api.v1.inflation-rates.store'), [...['year' => 2023, 'rate' => 5], ...$override])
        ->assertJsonValidationErrors([$field]);
})->with([
    'missing year' => [['year' => null], 'year'],
    'too early year' => [['year' => 1899], 'year'],
    'future year' => fn () => [['year' => now()->year + 1], 'year'],
    'missing rate' => [['rate' => null], 'rate'],
    'not a number' => [['rate' => 'high'], 'rate'],
    'too many decimals' => [['rate' => 1.234], 'rate'],
    'minus 100 percent' => [['rate' => -100], 'rate'],
    'below minus 100 percent' => [['rate' => -150], 'rate'],
    'too large rate' => [['rate' => 1000.01], 'rate'],
]);

it('stores the largest allowed rate', function () {
    Sanctum::actingAs(User::factory()->create(), ['*']);

    $this->postJson(route('api.v1.inflation-rates.store'), ['year' => 2023, 'rate' => 1000])
        ->assertCreated()
        ->assertJsonPath('rate', '1000.00');
});

it('reminds the user to review the rates when the base currency changes', function (bool $hasRates) {
    Queue::fake([GetCurrencyRatesJob::class]);
    $user = User::factory()->create(['language' => 'en']);
    Currency::factory()->for($user)->create(['base' => true]);
    $newBase = Currency::factory()->for($user)->create(['base' => null]);
    if ($hasRates) {
        InflationRate::factory()->for($user)->create();
    }

    $this->actingAs($user)->post(route('currencies.setDefault', $newBase))->assertRedirect();

    expect($newBase->refresh()->base)->toBeTrue();
    $messages = json_encode(session()->all());
    expect(str_contains($messages, 'Please review your inflation rates'))->toBe($hasRates);
})->with(['with rates' => true, 'without rates' => false]);

it('does not change the base currency on a GET request', function () {
    $user = User::factory()->create();
    Currency::factory()->for($user)->create(['base' => true]);
    $other = Currency::factory()->for($user)->create(['base' => null]);

    $this->actingAs($user)->get(route('currencies.setDefault', $other))->assertMethodNotAllowed();

    expect($other->refresh()->base)->toBeNull();
});

it('has a guided tour on the page', function () {
    $this->actingAs(User::factory()->create())
        ->getJson(route('api.v1.onboarding.show', ['topic' => 'InflationRates']))
        ->assertOk()
        ->assertJsonPath('steps.0.tour', true);
});

it('gives a factory batch distinct years per user, and explicit years to any user', function () {
    $years = InflationRate::factory()->for(User::factory())->count(60)->create()->pluck('year');
    expect($years->unique())->toHaveCount(60);

    InflationRate::factory()->create(['year' => $years->first()]);
    expect(InflationRate::where('year', $years->first())->count())->toBe(2);

    // A reused instance gets the full range of years again in each unsaved batch
    $all = now()->year - 1950 + 1;
    $factory = InflationRate::factory()->for(User::factory()->create())->count($all);
    expect($factory->make()->pluck('year')->unique())->toHaveCount($all)
        ->and($factory->make()->pluck('year')->unique())->toHaveCount($all);
});
