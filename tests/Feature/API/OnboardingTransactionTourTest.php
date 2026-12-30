<?php

use App\Models\User;

it('offers a guided tour of the transaction form', function (string $topic) {
    $this->actingAs(User::factory()->create())
        ->getJson(route('api.v1.onboarding.show', ['topic' => $topic]))
        ->assertOk()
        ->assertJsonPath('steps.0.tour', true);
})->with(['TransactionStandard', 'TransactionInvestment']);
