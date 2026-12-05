<?php

use App\Models\Currency;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/*
 * Category and account filters must be read from validated input only. A malformed query string
 * is rejected with 422, and one hidden behind a valid JSON body (which wins validation) is ignored
 * instead of reaching the query builder and causing a 500.
 */

beforeEach(function () {
    $user = User::factory()->create();
    Currency::factory()->for($user)->fromIsoCodes(['USD'])->create(['base' => true]);
    Sanctum::actingAs($user, ['read']);
});

$malformedCategories = ['categories' => ['a' => ['x', 'y']]];
$malformedSelection = ['accountSelection' => 'everything'];

it('validates the budget chart filters', function () use ($malformedCategories, $malformedSelection) {
    $this->getJson(route('api.v1.reports.budget-chart', $malformedCategories))
        ->assertJsonValidationErrors('categories.a');
    $this->getJson(route('api.v1.reports.budget-chart', $malformedSelection))
        ->assertJsonValidationErrors('accountSelection');
    $this->json('GET', route('api.v1.reports.budget-chart', $malformedCategories), ['categories' => [1]])
        ->assertOk();
});

it('validates the scheduled items filters', function () use ($malformedCategories, $malformedSelection) {
    $this->getJson(route('api.v1.transactions.scheduled-items', $malformedCategories))
        ->assertJsonValidationErrors('categories.a');
    $this->getJson(route('api.v1.transactions.scheduled-items', $malformedSelection))
        ->assertJsonValidationErrors('accountSelection');
    $this->json('GET', route('api.v1.transactions.scheduled-items', $malformedCategories), ['categories' => [1]])
        ->assertOk();
});

it('validates the find transactions category filter', function () use ($malformedCategories) {
    $this->getJson(route('api.v1.transactions.index', $malformedCategories))
        ->assertJsonValidationErrors('categories.a');
    $this->json('GET', route('api.v1.transactions.index', $malformedCategories), ['categories' => [1]])
        ->assertOk();
});

it('validates the cashflow account filter', function () {
    $this->getJson(route('api.v1.reports.cashflow', ['accountEntity' => 'abc']))
        ->assertJsonValidationErrors('accountEntity');
    $this->getJson(route('api.v1.reports.cashflow', ['accountEntity' => ['a' => 'x']]))
        ->assertJsonValidationErrors('accountEntity');
});
