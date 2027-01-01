<?php

use App\Models\User;

it('opens and closes the quick action bar', function () {
    $this->actingAs(User::factory()->create(['language' => 'en']));
    // The closed bar is moved out of the window
    $inWindow = "(() => { const bar = document.querySelector('#quick-action-bar').getBoundingClientRect(); return bar.width > 0 && bar.right <= window.innerWidth; })()";

    $page = visit(route('home'));
    $this->waitUntil($page, "window.coreui?.Sidebar.getInstance(document.querySelector('#quick-action-bar'))");
    $page->assertScript($inWindow, false);

    $page->click('[dusk="quick-action-bar-toggler"]');
    $this->waitUntil($page, $inWindow);

    $page->click('[dusk="quick-action-bar-close"]');
    $this->waitUntil($page, "!{$inWindow}");
    $page->assertNoJavaScriptErrors();
})->group('extended');
