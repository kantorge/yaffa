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

it('keeps all digits of the quoted price', function (string $factor, float $quote, float $expected) {
    $investment = new Investment(['provider_price_factor' => $factor]);

    expect($investment->convertProviderPrice($quote))->toBe($expected);
})->with([
    'main unit' => ['1', 1234.567890123456, 1234.567890123456],
    '1/100' => ['0.01', 1234.567890123456, 12.34567890123456],
    'scientific notation' => ['0.001', 1.0E-7, 1.0E-10],
]);

it('saves all digits of a quote in the main currency unit', function () {
    $investment = priceFactorInvestment(User::factory()->create());
    fakeProviderQuote('2024-01-15', 12345.6789012345);

    app(InvestmentService::class)->fetchAndSavePrices($investment);

    $this->assertDatabaseHas('investment_prices', [
        'investment_id' => $investment->id,
        'price' => '12345.6789012345',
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

function priceFactorPayload(Investment $investment, array $overrides = []): array
{
    return [
        ...$investment->only(['name', 'symbol', 'investment_group_id', 'currency_id', 'investment_price_provider']),
        ...$overrides,
    ];
}

/** Update an investment that uses Alpha Vantage with a factor of 0.01, and return the stored factor. */
function factorAfterUpdate(array $overrides): string
{
    $investment = priceFactorInvestment(User::factory()->create(), [
        'investment_price_provider' => 'alpha_vantage',
        'provider_price_factor' => '0.01',
    ]);

    // The new name proves that the update was saved
    test()->actingAs($investment->user)
        ->patch(route('investments.update', $investment), priceFactorPayload($investment, ['name' => 'Renamed', ...$overrides]))
        ->assertSessionHasNoErrors()
        ->assertRedirectToRoute('investments.index');

    expect($investment->refresh()->name)->toBe('Renamed');

    return (string) $investment->provider_price_factor;
}

it('stores the factor that belongs to the provider', function (array $overrides, string $expected) {
    expect(factorAfterUpdate($overrides))->toBe($expected);
})->with([
    'same provider, new factor' => [['provider_price_factor' => '0.001'], '0.001000'],
    'same provider, no factor' => [[], '0.010000'],
    'changed provider, no factor' => [['investment_price_provider' => 'web_scraping', 'provider_settings' => ['url' => 'https://example.com/price', 'selector' => '.price']], '1.000000'],
    'changed provider, new factor' => [['investment_price_provider' => 'web_scraping', 'provider_settings' => ['url' => 'https://example.com/price', 'selector' => '.price'], 'provider_price_factor' => '0.001'], '0.001000'],
    'no provider, no factor' => [['investment_price_provider' => ''], '1.000000'],
    'no provider, but a factor' => [['investment_price_provider' => '', 'provider_price_factor' => '0.01'], '1.000000'],
]);

it('stores 1 for a new investment without a provider', function () {
    $user = User::factory()->create();
    $template = priceFactorInvestment($user, ['investment_price_provider' => null]);

    $this->actingAs($user)
        ->post(route('investments.store'), priceFactorPayload($template, [
            'name' => 'New investment',
            'symbol' => 'NEW',
            'provider_price_factor' => '0.01',
        ]))
        ->assertSessionHasNoErrors();

    expect((string) Investment::where('name', 'New investment')->sole()->provider_price_factor)->toBe('1.000000');
});

it('accepts any numerically equal form of a supported factor', function (mixed $factor, string $stored, float $price) {
    expect(factorAfterUpdate(['provider_price_factor' => $factor]))->toBe($stored);

    fakeProviderQuote(Carbon::yesterday()->format('Y-m-d'), 500);
    $this->postJson(route('api.v1.investment-price-providers.test-fetch', ['providerKey' => 'alpha_vantage']), [
        'symbol' => 'TSCO.LON',
        'provider_price_factor' => $factor,
    ])->assertOk()->assertJsonPath('price', fn (int|float $value) => (float) $value === $price);
})->with([
    ['1.000000', '1.000000', 500.0],
    ['0.010000', '0.010000', 5.0],
    ['0.001000', '0.001000', 0.5],
    ['1e-2', '0.010000', 5.0],
    ['.01', '0.010000', 5.0],
    'number' => [0.001, '0.001000', 0.5],
]);

it('rejects unsupported and malformed factors', function (mixed $factor, ?string $providerKey) {
    $investment = priceFactorInvestment(User::factory()->create(), [
        'investment_price_provider' => 'alpha_vantage',
        'provider_price_factor' => '0.01',
    ]);
    $this->actingAs($investment->user);

    $this->patchJson(route('investments.update', $investment), priceFactorPayload($investment, [
        'investment_price_provider' => $providerKey,
        'provider_price_factor' => $factor,
    ]))->assertUnprocessable()->assertJsonValidationErrors(['provider_price_factor']);

    $this->postJson(route('api.v1.investment-price-providers.test-fetch', ['providerKey' => 'alpha_vantage']), [
        'symbol' => 'TSCO.LON',
        'provider_price_factor' => $factor,
    ])->assertUnprocessable()->assertJsonValidationErrors(['provider_price_factor']);

    expect((string) $investment->refresh()->provider_price_factor)->toBe('0.010000');
})->with([
    'zero' => ['0'],
    'unsupported' => ['0.5'],
    'negative' => ['-1'],
    'almost equal' => ['0.01000000000000000000001'],
    'text' => ['abc'],
    'array' => [['0.01']],
    'empty' => [''],
    'null' => [null],
    'boolean' => [true],
    'huge exponent' => ['1e999999999'],
    'tiny exponent' => ['1e-999999999'],
])->with([
    'with a provider' => ['alpha_vantage'],
    'without a provider' => [null],
]);
