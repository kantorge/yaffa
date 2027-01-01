<?php

use App\Models\AiProviderConfig;
use App\Models\User;

it('marks only the current account entity type in the menu', function (string $type, string $other) {
    $user = User::factory()->create();

    $html = $this->actingAs($user)
        ->get(route('account-entity.index', ['type' => $type]))
        ->assertOk()
        ->getContent();

    $activeLink = fn (string $type): string => '<a class="nav-link active" href="'
        . e(route('account-entity.index', ['type' => $type])) . '"';

    expect($html)
        ->toContain($activeLink($type))
        ->not->toContain($activeLink($other));
})->with([
    ['account', 'payee'],
    ['payee', 'account'],
]);

it('shows the AI upkeep pages in the menu only with an AI provider', function () {
    $user = User::factory()->create();
    $links = [route('category-learning.index'), route('ai-hints.index')];

    $this->actingAs($user)->get(route('tags.index'))->assertOk()
        ->assertDontSee($links[0])
        ->assertDontSee($links[1]);

    AiProviderConfig::factory()->for($user)->create();

    $this->actingAs($user)->get(route('tags.index'))->assertOk()
        ->assertSee($links[0])
        ->assertSee($links[1]);
});

it('loads the pages that no other automated test opens', function (string $route) {
    $this->actingAs(User::factory()->create())->get(route($route))->assertOk();
})->with(['ai-hints.index', 'report.schedules']);
