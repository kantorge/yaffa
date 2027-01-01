<?php

use App\Models\AccountEntity;
use App\Models\User;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;

/*
 * "Select account to open" in the main sidebar (accountJumpSelect.js).
 */

const JUMP_OPTIONS = "[...document.querySelectorAll('#jump_to_account-ts-dropdown [data-selectable]')]";

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->user->update(['language' => 'en']);
    $this->actingAs($this->user);
    $this->unused = AccountEntity::factory()->asAccount($this->user)->create(['name' => 'Zzz unused account', 'active' => true]);
    AccountEntity::factory()->asAccount($this->user)->create(['name' => 'Zzz closed account', 'active' => false]);
});

it('lists the most used accounts first and every active account, and opens the chosen one', function () {
    $page = visit(route('tags.index'));
    $this->waitUntil($page, "document.querySelector('#jump_to_account').tomselect");
    $requests = "performance.getEntriesByType('resource').filter((entry) => entry.name.includes('/reference-data')).length";
    $page->assertScript($requests, 0);

    $page->click('#jump_to_account + .ts-wrapper .ts-control');
    $this->waitUntil($page, JUMP_OPTIONS . '.length === ' . $this->user->accounts()->active()->count());
    $page->assertScript("document.querySelector('#jump_to_account-ts-dropdown .optgroup-header').textContent", 'Most used')
        ->assertScript("document.querySelector('#jump_to_account-ts-dropdown').textContent.includes('Zzz closed account')", false);

    $this->searchTomSelect($page, 'jump_to_account', 'zzz unused');
    $this->waitUntil($page, JUMP_OPTIONS . '.length === 1');
    $page->click("#jump_to_account-ts-dropdown [data-value=\"{$this->unused->id}\"]");
    $this->waitUntil($page, "location.href === '" . route('account-entity.show', $this->unused) . "'");
    $page->assertNoJavaScriptErrors();
});

it('still lists the accounts when the usage data cannot be loaded', function () {
    Event::listen(RouteMatched::class, function (RouteMatched $event) {
        abort_if($event->route->getName() === 'api.v1.reference-data.usage', 500);
    });

    $page = visit(route('tags.index'));
    $this->waitUntil($page, "document.querySelector('#jump_to_account').tomselect");
    $page->click('#jump_to_account + .ts-wrapper .ts-control');
    $this->waitUntil($page, JUMP_OPTIONS . '.length === ' . $this->user->accounts()->active()->count());
    $page->assertScript("document.querySelector('#jump_to_account-ts-dropdown .optgroup-header').textContent", 'Other');
});
