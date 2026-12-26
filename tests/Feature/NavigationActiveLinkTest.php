<?php

use App\Models\User;

it('opens the assets menu and marks only the current account entity type', function (string $type, string $other) {
    $user = User::factory()->create();

    $html = $this->actingAs($user)
        ->get(route('account-entity.index', ['type' => $type]))
        ->assertOk()
        ->getContent();

    $activeLink = fn (string $type): string => '<a class="nav-link active" href="'
        . e(route('account-entity.index', ['type' => $type])) . '"';

    expect($html)
        ->toMatch('/<li class="nav-group show"\s+aria-expanded="true"/')
        ->toContain($activeLink($type))
        ->not->toContain($activeLink($other));
})->with([
    ['account', 'payee'],
    ['payee', 'account'],
]);
