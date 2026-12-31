<?php

use App\Models\AccountEntity;
use App\Models\Category;
use App\Models\User;

/*
 * The account, payee and category lists show active rows by default, and keep the toggle in ?active=.
 */

it('filters the list by the active flag from the URL', function (string $list) {
    $user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    // The filter compares translated yes/no labels, so use another language than the default
    $user->update(['language' => 'hu']);
    $this->actingAs($user);

    foreach ([true, false] as $active) {
        match ($list) {
            'account' => AccountEntity::factory()->asAccount($user)->create(['active' => $active]),
            'payee' => AccountEntity::factory()->asPayee($user)->create(['active' => $active]),
            'category' => Category::factory()->for($user)->create(['active' => $active]),
        };
    }

    $url = fn (array $query = []) => $list === 'category'
        ? route('categories.index', $query)
        : route('account-entity.index', ['type' => $list, ...$query]);
    // The listed active states, e.g. "false,true"
    $states = "[...new Set(window.table.rows({ search: 'applied' }).data().toArray().map((row) => Boolean(row.active)))].sort().join()";
    $checked = fn (string $state) => "document.querySelector('#table_filter_active_{$state}').checked";

    $page = visit($url());
    $this->waitUntil($page, 'window.table !== undefined');
    $this->waitUntil($page, "{$states} === 'true'");
    $page->assertScript($checked('yes'), true)->assertQueryStringMissing('active');

    $page->click('label[for=table_filter_active_any]');
    $this->waitUntil($page, "{$states} === 'false,true'");
    $page->assertQueryStringHas('active', 'any');
    if ($list !== 'category') {
        $page->assertQueryStringHas('type', $list);
    }

    $page->click('label[for=table_filter_active_yes]');
    $this->waitUntil($page, "{$states} === 'true'");
    $page->assertQueryStringMissing('active');

    $page = visit($url(['active' => 'no']));
    $this->waitUntil($page, "window.table !== undefined && {$states} === 'false'");
    $page->assertScript($checked('no'), true)->assertNoJavaScriptErrors();

    // An unknown value falls back to the default
    $page = visit($url(['active' => 'maybe']));
    $this->waitUntil($page, "window.table !== undefined && {$states} === 'true'");
    $page->assertScript($checked('yes'), true);
})->with(['account', 'payee', 'category']);
