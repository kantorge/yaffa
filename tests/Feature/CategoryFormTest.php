<?php

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lists the parent categories alphabetically', function () {
    $user = User::factory()->create();
    foreach (['Zoo', 'Apple', 'Mango'] as $name) {
        Category::factory()->for($user)->create(['name' => $name, 'parent_id' => null]);
    }

    $this->actingAs($user)
        ->get(route('categories.create'))
        ->assertOk()
        ->assertViewHas('parents', fn ($parents) => $parents->values()->all() === ['Apple', 'Mango', 'Zoo']);
});

it('preselects the default aggregation', function () {
    $user = User::factory()->create();
    $category = Category::factory()->for($user)->create(['default_aggregation' => 'quarter']);

    $checked = fn (string $value) => '/id="default_aggregation_' . $value . '"[^>]*\schecked/';

    $html = $this->actingAs($user)->get(route('categories.create'))->getContent();
    expect($html)->toMatch($checked('month'));

    $html = $this->actingAs($user)->get(route('categories.edit', $category))->getContent();
    expect($html)->toMatch($checked('quarter'))
        ->not->toMatch($checked('month'));
});

it('rejects a parent for a category with subcategories', function () {
    $user = User::factory()->create();
    $parent = Category::factory()->for($user)->create(['parent_id' => null]);
    Category::factory()->for($user)->create(['parent_id' => $parent->id]);
    $other = Category::factory()->for($user)->create(['parent_id' => null]);

    $data = ['name' => $parent->name, 'active' => 1, 'default_aggregation' => 'month'];
    $url = route('categories.update', $parent);

    $this->actingAs($user)->patchJson($url, $data + ['parent_id' => $other->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['parent_id']);

    // The locked select is not submitted: saving the other fields still works
    $this->actingAs($user)->patchJson($url, $data)->assertRedirect();
    expect($parent->fresh()->parent_id)->toBeNull();
});

it('excludes the edited category from the parents and locks the parent of a category with subcategories', function () {
    $user = User::factory()->create();
    $parent = Category::factory()->for($user)->create(['parent_id' => null]);
    $child = Category::factory()->for($user)->create(['parent_id' => $parent->id]);
    $other = Category::factory()->for($user)->create(['parent_id' => null]);

    $this->actingAs($user)->get(route('categories.edit', $parent))
        ->assertOk()
        ->assertViewHas('parents', fn ($parents) => $parents->keys()->all() === [$other->id])
        ->assertViewHas('parentLocked', true);

    foreach ([$child, $other] as $category) {
        $this->actingAs($user)->get(route('categories.edit', $category))
            ->assertOk()
            ->assertViewHas('parentLocked', false);
    }
});

it('keeps a legacy parent that is not top level selected, so an unchanged save is rejected', function () {
    $user = User::factory()->create();
    $root = Category::factory()->for($user)->create(['parent_id' => null]);
    // Nesting deeper than one level was possible before it was enforced
    $middle = Category::factory()->for($user)->create(['parent_id' => $root->id]);
    $leaf = Category::factory()->for($user)->create(['parent_id' => $middle->id]);

    $html = $this->actingAs($user)->get(route('categories.edit', $leaf))->assertOk()->getContent();
    expect($html)->toMatch('/value="' . $middle->id . '"\s+data-suggestions-off="\d"\s+selected="selected"/');

    $this->actingAs($user)
        ->patchJson(route('categories.update', $leaf), [
            'name' => $leaf->name,
            'active' => 1,
            'parent_id' => $middle->id,
            'default_aggregation' => 'month',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['parent_id']);

    expect($leaf->fresh()->parent_id)->toBe($middle->id);
});

it('shows the form validation errors as notifications', function () {
    $user = User::factory()->create(['language' => 'en']);
    $parent = Category::factory()->for($user)->create(['parent_id' => null]);
    Category::factory()->for($user)->create(['parent_id' => $parent->id]);
    $other = Category::factory()->for($user)->create(['parent_id' => null]);

    $this->actingAs($user)
        ->from(route('categories.edit', $parent))
        ->patch(route('categories.update', $parent), [
            'name' => '',
            'active' => 1,
            'parent_id' => $other->id,
            'default_aggregation' => 'month',
        ])
        ->assertRedirect(route('categories.edit', $parent));

    $messages = collect(session('notification_collection'))->where('type', 'danger')->pluck('message');
    expect($messages)->toContain('A category with subcategories cannot have a parent category.')
        ->and($messages)->toHaveCount(2);
});

it('ignores only the edited category in the unique name check, not one named in the input', function () {
    $user = User::factory()->create();
    $existing = Category::factory()->for($user)->create(['name' => 'Groceries', 'parent_id' => null]);
    $edited = Category::factory()->for($user)->create(['name' => 'Food', 'parent_id' => null]);

    $this->actingAs($user)
        ->patchJson(route('categories.update', $edited), [
            'name' => 'Groceries',
            'active' => 1,
            'default_aggregation' => 'month',
            'category' => $existing->id,
        ])
        ->assertJsonValidationErrors(['name']);
});
