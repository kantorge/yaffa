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

it('renders the moved pages with their menu group in the breadcrumbs', function (string $route, string $group) {
    $html = $this->actingAs(User::factory()->create(['language' => 'en']))
        ->get(route($route))
        ->assertOk()
        ->getContent();

    expect(preg_match('/<ol class="breadcrumb[^>]*>(.*?)<\/ol>/s', $html, $breadcrumb))->toBe(1)
        ->and($breadcrumb[1])->toMatch('/>\s*' . $group . '\s*</');
})->with([
    ['account-groups.index', 'Settings'],
    ['investment-groups.index', 'Settings'],
    ['tags.index', 'Settings'],
    ['currencies.index', 'Settings'],
    ['inflation-rates.index', 'Settings'],
    ['user.ai-settings', 'Settings'],
    ['user.investment-provider-settings', 'Settings'],
    ['user.maintenance', 'Settings'],
    ['transaction-templates.index', 'Transactions'],
    ['reports.transactions', 'Transactions'],
    ['reports.budgetchart', 'Planning'],
    ['report.schedules', 'Planning'],
    ['reports.investment_timeline', 'Reports'],
    ['category-learning.index', 'Automation'],
    ['ai-hints.index', 'Automation'],
]);
