<?php

use App\Contracts\InvestmentPriceProvider;
use App\Models\Currency;
use App\Models\Investment;
use App\Models\InvestmentGroup;
use App\Models\User;
use App\Services\InvestmentPriceProviderContextResolver;
use App\Services\InvestmentService;
use Carbon\Carbon;

function priceFactorInvestment(User $user, array $attributes = []): Investment
{
    return Investment::factory()->for($user)->create([
        'currency_id' => Currency::factory()->for($user)->create()->id,
        'investment_group_id' => InvestmentGroup::factory()->for($user)->create()->id,
        ...$attributes,
    ]);
}

function fakeProviderQuote(string $date, float $price): void
{
    $provider = Mockery::mock(InvestmentPriceProvider::class);
    $provider->shouldReceive('fetchPrices')->once()->andReturn([['date' => $date, 'price' => $price]]);

    $contextResolver = Mockery::mock(InvestmentPriceProviderContextResolver::class);
    $contextResolver->shouldReceive('resolve')->once()->andReturn([
        'provider' => $provider,
        'investment_settings' => [],
        'credentials' => [],
    ]);

    app()->instance(InvestmentPriceProviderContextResolver::class, $contextResolver);
}

it('converts subunit quotes to the investment currency when saving fetched prices', function () {
    $investment = priceFactorInvestment(User::factory()->create(), ['provider_price_factor' => '0.01']);
    fakeProviderQuote('2024-01-15', 382.45);

    $prices = app(InvestmentService::class)->fetchAndSavePrices($investment);

    expect($prices[0]['price'])->toBe(3.8245);
    $this->assertDatabaseHas('investment_prices', [
        'investment_id' => $investment->id,
        'date' => '2024-01-15',
        'price' => '3.8245000000',
    ]);
});

it('converts the price of a test fetch', function () {
    fakeProviderQuote(Carbon::yesterday()->format('Y-m-d'), 382.45);

    $this->actingAs(User::factory()->create())
        ->postJson(route('api.v1.investment-price-providers.test-fetch', ['providerKey' => 'alpha_vantage']), [
            'symbol' => 'TSCO.LON',
            'provider_price_factor' => '0.01',
        ])
        ->assertOk()
        ->assertJsonPath('price', 3.8245);
});

it('saves the factor, keeps it when omitted and rejects unsupported values', function () {
    $user = User::factory()->create();
    $investment = priceFactorInvestment($user);
    $payload = $investment->only(['name', 'symbol', 'investment_group_id', 'currency_id']);
    $this->actingAs($user);

    $this->patch(route('investments.update', $investment), [...$payload, 'provider_price_factor' => '0.01'])
        ->assertSessionHasNoErrors()
        ->assertRedirectToRoute('investments.index');
    expect((string) $investment->refresh()->provider_price_factor)->toBe('0.010000');

    $this->get(route('investments.edit', $investment))
        ->assertSee('<option value="0.01" selected', false);

    // The new name proves that the update without the factor was saved
    $this->patch(route('investments.update', $investment), [...$payload, 'name' => 'Renamed investment'])
        ->assertSessionHasNoErrors()
        ->assertRedirectToRoute('investments.index');
    $investment->refresh();
    expect($investment->name)->toBe('Renamed investment')
        ->and((string) $investment->provider_price_factor)->toBe('0.010000');

    $this->patchJson(route('investments.update', $investment), [...$payload, 'provider_price_factor' => '0'])
        ->assertJsonValidationErrors(['provider_price_factor']);
});
