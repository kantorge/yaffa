<?php

use App\Models\Investment;
use App\Models\User;

it('shows the investments first on a phone, with search and filters one tap away', function () {
    $user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($user);
    $investment = Investment::factory()->withUser($user)->create(['active' => true, 'name' => 'Mobile layout fund']);
    Investment::factory()->withUser($user)->count(30)->create(['active' => true]);

    $page = visit(route('investments.index'))->resize(390, 844);
    $this->waitUntil($page, "window.investments?.some(row => row.id === {$investment->id})", 20000);

    $visible = fn (string $selector) => "document.querySelector('{$selector}').checkVisibility({ visibilityProperty: true })";
    $page->assertScript($visible('#cardActions'), false)
        ->assertScript($visible('#mobileActions'), true)
        ->assertScript($visible('#filterPanel'), false)
        ->assertScript("document.querySelector('#investmentSummary').getBoundingClientRect().top < innerHeight / 2", true)
        // Only active investments are listed by default
        ->assertScript("document.querySelector('#activeFilterCount').textContent", '1');

    $page->type('#mobileSearch', 'Mobile layout');
    $this->waitUntil($page, "document.querySelectorAll('#investmentSummary tbody tr').length === 1");
    $page->assertScript("document.querySelector('#table_filter_search_text').value", 'Mobile layout');

    $page->click('[data-coreui-target="#filterPanel"][data-coreui-toggle]');
    $this->waitUntil($page, "document.querySelector('#filterPanel').matches('.show:not(.showing)')");
    $page->click('label[for="table_filter_active_any"]');
    $this->waitUntil($page, "document.querySelector('#activeFilterCount').hidden");
    $page->click('#investment-group-tree-container li li:first-child .jstree-anchor');
    $this->waitUntil($page, "document.querySelector('#activeFilterCount').textContent === '1' && !document.querySelector('#activeFilterCount').hidden");
    $page->click('#filterPanel .btn-close');
    $this->waitUntil($page, '!' . $visible('#filterPanel'));

    // From lg, the same filters are a card in the sidebar
    $page->resize(1366, 768);
    $page->assertScript($visible('#cardActions'), true)
        ->assertScript($visible('#cardFilters'), true)
        ->assertScript($visible('#mobileActions'), false)
        ->assertScript($visible('#mobileSearch'), false);

    // Collapsing that card does not empty the side panel, where the toggle is hidden
    $page->click('[data-coreui-target="#cardFilters"]');
    $this->waitUntil($page, "document.querySelector('#cardFilters').matches('.collapse:not(.show)')");
    $page->assertScript($visible('#cardFilters'), false);
    $page->resize(390, 844);
    $page->click('[data-coreui-target="#filterPanel"][data-coreui-toggle]');
    $this->waitUntil($page, $visible('#cardFilters'));
    $page->assertNoJavaScriptErrors();
});
