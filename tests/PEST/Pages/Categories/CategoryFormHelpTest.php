<?php

use App\Models\User;

it('opens the field help on click and closes it with Escape or when the focus leaves', function () {
    $this->actingAs(User::where('email', 'demo@yaffa.cc')->firstOrFail());

    $page = visit(route('categories.create'));
    $trigger = '[aria-describedby="description-help"].help-popover-trigger';

    $page->assertMissing('.help-popover')
        ->click($trigger)
        ->assertVisible('.help-popover')
        ->keys('[aria-expanded="true"].help-popover-trigger', 'Escape')
        ->assertMissing('.help-popover')
        // Reading the text keeps it open; focus going nowhere closes it
        ->click($trigger)
        ->click('.help-popover .popover-body')
        ->assertVisible('.help-popover');
    $page->script('() => document.activeElement.blur()');
    $page->assertMissing('.help-popover');
})->group('critical');
