<?php

use App\Models\User;

// The schedule sets the dates, so a leftover date in the disabled field would be misleading
it('clears the date while the transaction is scheduled', function (string $type) {
    $this->actingAs(User::where('email', 'demo@yaffa.cc')->firstOrFail());

    $page = visit("/transactions/create/{$type}");
    $this->waitUntil($page, "document.querySelector('#{$type}-date')?.value !== ''");

    $page->click('[dusk="checkbox-transaction-schedule"]');
    $this->waitUntil($page, "document.querySelector('#{$type}-date').value === '' && document.querySelector('#{$type}-date').disabled");
    $page->assertSeeIn("label[for=\"{$type}-date\"]", __('Set by the schedule'));

    $page->click('[dusk="checkbox-transaction-schedule"]');
    $this->waitUntil($page, "document.querySelector('#{$type}-date').value !== '' && !document.querySelector('#{$type}-date').disabled");
})->with(['standard', 'investment']);
