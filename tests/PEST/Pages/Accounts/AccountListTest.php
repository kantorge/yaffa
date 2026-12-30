<?php

use App\Models\AccountEntity;
use App\Models\AccountGroup;
use App\Models\Currency;
use App\Models\User;

it('filters the account list by status and by name', function () {
    $user = User::factory()->create(['language' => 'en']);
    Currency::factory()->for($user)->create(['base' => true]);
    AccountGroup::factory()->for($user)->create(['name' => 'Default Group']);
    AccountEntity::factory()->asAccount($user)->count(4)->create(['active' => true]);
    AccountEntity::factory()->asAccount($user)->create(['active' => true, 'name' => 'Searched account']);
    AccountEntity::factory()->asAccount($user)->count(3)->create(['active' => false]);
    $this->actingAs($user);
    $search = '[dusk="input-table-filter-search"]';

    $page = visit(route('account-entity.index', ['type' => 'account']));
    $this->waitForTableRowCount($page, '#table', 8);
    $page->assertPresent('[dusk="table-accounts"]');

    $page->click('label[for=table_filter_active_no]');
    $this->waitForTableRowCount($page, '#table', 3);
    $page->click('label[for=table_filter_active_yes]');
    $this->waitForTableRowCount($page, '#table', 5);
    $page->click('label[for=table_filter_active_any]');
    $this->waitForTableRowCount($page, '#table', 8);

    // These lists filter on keyup, which type() does not send
    $page->clear($search)->typeSlowly($search, 'Searched account', 5);
    $this->waitForTableRowCount($page, '#table', 1);
    $page->clear($search)->typeSlowly($search, 'dummy', 5);
    $this->waitForTableRowCount($page, '#table', 0);
    $page->assertNoJavaScriptErrors();
})->group('extended');
