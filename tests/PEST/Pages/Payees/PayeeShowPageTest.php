<?php

use App\Models\User;

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($this->user);

    // The payee with the most standard transactions, so the list is never empty
    $this->payee = $this->user->payees()
        ->withCount(['transactionsStandardFrom', 'transactionsStandardTo'])
        ->get()
        ->sortByDesc(fn ($payee) => $payee->transactions_standard_from_count + $payee->transactions_standard_to_count)
        ->firstOrFail();
});

const PAYEE_LIST_ROWS = "$('#tab-transaction-list .dt-scroll-body table').DataTable().rows({ search: 'applied' }).count()";

it('shows the overview and the report tabs', function () {
    $page = visit(route('account-entity.show', $this->payee));
    $this->waitUntil($page, "document.querySelector('#payeeOverviewCard')");

    $page->assertSee($this->payee->name)
        ->assertPresent('#payeeSchedulesCard')
        ->assertPresent('#nav-summary')
        ->assertPresent('#nav-transaction-list')
        ->assertPresent('#nav-monthly-breakdown')
        ->assertNoJavaScriptErrors();
});

it('lists only this payee\'s transactions once the date range is cleared', function () {
    $page = visit(route('account-entity.show', $this->payee));
    $this->waitUntil($page, "document.querySelector('#dateRangeFilterClear')");

    $page->click('#dateRangeFilterClear')
        ->click('#nav-transaction-list');
    $this->waitUntil($page, PAYEE_LIST_ROWS . ' === window.overview.count');

    // The list scrolls instead of paging, and is searched from the actions card
    $page->assertPresent('#tab-transaction-list .dt-scroll-body')
        ->assertMissing('#tab-transaction-list .dt-paging')
        ->assertMissing('#tab-transaction-list .dt-search')
        ->type('#payeeActionsCard #table_filter_search_text', 'no such transaction');
    $this->waitUntil($page, PAYEE_LIST_ROWS . ' === 0');
    $page->click('#table_filter_search_text_clear');
    $this->waitUntil($page, PAYEE_LIST_ROWS . ' > 0');

    $page->assertNoJavaScriptErrors();
});

it('links the payee list names to the show page', function () {
    $page = visit(route('account-entity.index', ['type' => 'payee']));
    $this->waitUntil($page, 'window.table !== undefined');

    $page->assertPresent('#table a[href="' . route('account-entity.show', $this->payee) . '"]');
});

it('forbids showing another user\'s payee', function () {
    $other = User::where('id', '!=', $this->user->id)->first();
    if ($other === null) {
        $this->markTestSkipped('No second user in the demo data');
    }
    $foreign = $other->payees()->first();
    if ($foreign === null) {
        $this->markTestSkipped('Second user has no payee');
    }

    $this->get(route('account-entity.show', $foreign))->assertForbidden();
});
