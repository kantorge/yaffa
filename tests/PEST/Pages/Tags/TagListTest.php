<?php

use App\Models\User;

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($this->user);
});

it('filters the tag list by status and by name', function () {
    $search = '[dusk="input-table-filter-search"]';
    $total = $this->user->tags()->count();

    $page = visit(route('tags.index'));
    $this->waitForTableRowCount($page, '#table', $total);
    $page->assertPresent('[dusk="table-tags"]');

    $page->click('label[for=table_filter_active_no]');
    $this->waitForTableRowCount($page, '#table', $this->user->tags()->where('active', false)->count());
    $page->click('label[for=table_filter_active_yes]');
    $this->waitForTableRowCount($page, '#table', $this->user->tags()->where('active', true)->count());
    $page->click('label[for=table_filter_active_any]');
    $this->waitForTableRowCount($page, '#table', $total);

    $page->type($search, $this->user->tags()->firstOrFail()->name);
    $this->waitForTableRowCount($page, '#table', 1);
    $page->type($search, 'dummy');
    $this->waitForTableRowCount($page, '#table', 0);
    $page->click('#table_filter_search_text_clear');
    $this->waitForTableRowCount($page, '#table', $total);
    $page->assertNoJavaScriptErrors();
})->group('extended');

it('deletes a tag from the list only after confirmation', function () {
    $tag = $this->user->tags()->firstOrFail();
    $delete = "[dusk=\"table-tags\"] button.data-delete[data-id=\"{$tag->id}\"]";

    $page = visit(route('tags.index'));
    $this->waitUntil($page, "document.querySelector('{$delete}')");

    $page->click($delete);
    $this->waitForTextIn($page, '.swal2-popup', 'Are you sure you want to delete this item?');
    $page->click('.swal2-cancel');
    $this->waitUntil($page, "!document.querySelector('.swal2-container')");
    $page->assertSeeIn('#table', $tag->name);
    $this->assertModelExists($tag);

    $page->click($delete);
    $this->confirmSwal($page);
    $this->waitForTextIn($page, '.toast.bg-success', 'Tag deleted');
    $page->assertDontSeeIn('[dusk="table-tags"]', $tag->name)
        ->assertNoJavaScriptErrors();
    $this->assertModelMissing($tag);
})->group('extended');
