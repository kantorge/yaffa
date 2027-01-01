<?php

use App\Models\AccountEntity;
use App\Models\Category;
use App\Models\User;

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($this->user);
});

it('filters the category list by status, level and name', function () {
    $search = '[dusk="input-table-filter-search"]';
    Category::factory()->for($this->user)->create([
        'name' => 'Searched category',
        'parent_id' => null,
        'active' => false,
    ]);
    $total = $this->user->categories()->count();

    $page = visit(route('categories.index'));
    // Only active categories are listed by default
    $this->waitForTableRowCount($page, '#table', $this->user->categories()->where('active', true)->count());
    $page->assertPresent('[dusk="table-categories"]');

    $page->click('label[for=table_filter_active_no]');
    $this->waitForTableRowCount($page, '#table', $this->user->categories()->where('active', false)->count());
    $page->click('label[for=table_filter_active_yes]');
    $this->waitForTableRowCount($page, '#table', $this->user->categories()->where('active', true)->count());
    $page->click('label[for=table_filter_active_any]');
    $this->waitForTableRowCount($page, '#table', $total);

    $page->click('label[for=table_filter_category_level_parent]');
    $this->waitForTableRowCount($page, '#table', $this->user->categories()->whereNull('parent_id')->count());
    $page->click('label[for=table_filter_category_level_child]');
    $this->waitForTableRowCount($page, '#table', $this->user->categories()->whereNotNull('parent_id')->count());
    $page->click('label[for=table_filter_category_level_any]');
    $this->waitForTableRowCount($page, '#table', $total);

    $page->type($search, 'Searched category');
    $this->waitForTableRowCount($page, '#table', 1);
    $page->type($search, 'dummy');
    $this->waitForTableRowCount($page, '#table', 0);
    $page->click('#table_filter_search_text_clear');
    $this->waitForTableRowCount($page, '#table', $total);
    $page->assertNoJavaScriptErrors();
})->group('extended');

it('only offers to delete a category that is not in use', function () {
    $category = fn (?Category $parent = null) => Category::factory()->for($this->user)->create(['parent_id' => $parent?->id]);
    $payee = fn (?Category $default = null) => AccountEntity::factory()->asPayee($this->user, ['category_id' => $default?->id])->create();

    $unused = $category();
    $withChild = $category();
    $category($withChild);
    $defaultOfPayee = $category();
    $payee($defaultOfPayee);
    $preferredByPayee = $category();
    $payee()->categoryPreference()->attach($preferredByPayee->id, ['preferred' => true]);
    $deferredByPayee = $category();
    $payee()->categoryPreference()->attach($deferredByPayee->id, ['preferred' => false]);

    $page = visit(route('categories.index', ['active' => 'any']));
    $this->waitUntil($page, "document.querySelector('#table button[data-id=\"{$unused->id}\"]')");

    $page->assertPresent("#table button.deleteIcon[data-id='{$unused->id}']");
    foreach ([$withChild, $defaultOfPayee, $preferredByPayee, $deferredByPayee] as $used) {
        $page->assertNotPresent("#table button.deleteIcon[data-id='{$used->id}']")
            ->assertPresent("#table button[data-id='{$used->id}']:not(.deleteIcon)");
    }
    $page->assertNoJavaScriptErrors();
})->group('extended');

it('marks unused values in their own columns when the tag requirement column is shown', function () {
    $category = Category::factory()->for($this->user)->create([
        'parent_id' => null,
        'active' => true,
        'tag_requirement' => 'required',
    ]);

    $page = visit(route('categories.index'));
    $this->waitUntil($page, "document.querySelector('#table button[data-id=\"{$category->id}\"]')");

    // Parent, transactions, budgets, first and last transaction; not the tag requirement (4th)
    $marked = $page->script("[...document.querySelector('#table button[data-id=\"{$category->id}\"]').closest('tr').cells].flatMap((cell, index) => cell.classList.contains('not-set') ? [index] : [])");
    expect($marked)->toBe([1, 4, 5, 6, 7]);
})->group('extended');
