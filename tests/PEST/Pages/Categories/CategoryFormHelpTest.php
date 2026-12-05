<?php

use App\Models\User;

it('opens the field help on click and closes it with Escape', function () {
    $this->actingAs(User::where('email', 'demo@yaffa.cc')->firstOrFail());

    $page = visit(route('categories.create'));

    $page->assertMissing('.help-popover')
        ->click('[aria-describedby="description-help"].help-popover-trigger')
        ->assertVisible('.help-popover')
        ->keys('[aria-expanded="true"].help-popover-trigger', 'Escape')
        ->assertMissing('.help-popover');
})->group('critical');
