<?php

use App\Models\User;

it('stores a preference with a valid key', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->putJson('/api/v1/users/me/preferences/dashboardWidgetSeen-this_Month1')->assertOk();

    expect($user->hasFlag('dashboardWidgetSeen-this_Month1'))->toBeTrue();
});

it('refuses a key that is unsafe to print into a page, or too long', function (string $key) {
    $user = User::factory()->create();

    $this->actingAs($user)->putJson('/api/v1/users/me/preferences/' . rawurlencode($key))->assertNotFound();

    expect($user->flags()->count())->toBe(0);
})->with([
    'markup' => 'dashboardWidgetSeen-<!--<script>',
    'too long' => str_repeat('a', 101),
]);
