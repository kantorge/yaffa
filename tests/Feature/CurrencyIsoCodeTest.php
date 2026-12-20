<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('accepts three letters as an ISO code, in any case', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson(route('currencies.store'), ['name' => 'Some currency', 'iso_code' => 'xqz'])
        ->assertSessionHasNoErrors();

    expect($user->currencies()->value('iso_code'))->toBe('XQZ');
});

it('refuses an ISO code that amounts cannot be displayed with', function (string $isoCode) {
    $this->actingAs(User::factory()->create())
        ->postJson(route('currencies.store'), ['name' => 'Some currency', 'iso_code' => $isoCode])
        ->assertUnprocessable()->assertJsonValidationErrors('iso_code');
})->with(['digit' => 'A1B', 'accented letter' => 'ÉUR', 'space' => 'EU ', 'too short' => 'EU']);
