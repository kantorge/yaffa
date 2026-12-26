<?php

use App\Models\Currency;
use App\Models\Investment;
use App\Models\InvestmentPrice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->createForUser($this->user, Currency::class);
    $this->investment = Investment::factory()->for($this->user)->withUser($this->user)->create();
});

it('ignores only the edited price in the unique date check, not an id given in the input', function () {
    $existing = InvestmentPrice::factory()->for($this->investment)->create(['date' => '2024-01-15']);
    $edited = InvestmentPrice::factory()->for($this->investment)->create(['date' => '2024-01-16']);

    $this->actingAs($this->user)
        ->putJson(route('api.v1.investment-prices.update', $edited), [
            'investment_id' => $this->investment->id,
            'date' => '2024-01-15',
            'price' => 100,
            'id' => $existing->id,
        ])
        ->assertJsonValidationErrors(['date']);
});

it('updates a price without changing its date or sending its id', function () {
    $price = InvestmentPrice::factory()->for($this->investment)->create(['date' => '2024-01-15']);

    $this->actingAs($this->user)
        ->putJson(route('api.v1.investment-prices.update', $price), [
            'investment_id' => $this->investment->id,
            'date' => '2024-01-15',
            'price' => 123,
        ])
        ->assertOk()
        ->assertJsonPath('price.price', '123.0000000000');
});
