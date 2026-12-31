<?php

use App\Models\Investment;
use App\Models\InvestmentGroup;
use App\Models\User;

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($this->user);
});

it('filters the investment group list by name', function () {
    $search = '[dusk="input-table-filter-search"]';
    InvestmentGroup::factory()->for($this->user)->create(['name' => 'Searched investment group']);
    InvestmentGroup::factory()->for($this->user)->create();

    $page = visit(route('investment-groups.index'));
    $this->waitForTableRowCount($page, '#table', $this->user->investmentGroups()->count());
    $page->assertPresent('[dusk="table-investment-groups"]');

    $page->type($search, 'Searched investment group');
    $this->waitForTableRowCount($page, '#table', 1);
    $page->type($search, '_dummy_');
    $this->waitForTableRowCount($page, '#table', 0);
    $page->assertNoJavaScriptErrors();
})->group('extended');

it('only offers to delete an investment group without investments', function () {
    $unused = InvestmentGroup::factory()->for($this->user)->create();
    $used = InvestmentGroup::factory()->for($this->user)->create();
    Investment::factory()->for($this->user)->for($used)->create([
        'currency_id' => $this->user->currencies()->firstOrFail()->id,
    ]);

    $page = visit(route('investment-groups.index'));
    $this->waitUntil($page, "document.querySelector('#table button[data-id=\"{$used->id}\"]')");

    $page->assertPresent("#table button.deleteIcon[data-id='{$unused->id}']")
        ->assertNotPresent("#table button.deleteIcon[data-id='{$used->id}']")
        ->assertPresent("#table button[data-id='{$used->id}']:not(.deleteIcon)")
        ->assertNoJavaScriptErrors();
})->group('extended');
