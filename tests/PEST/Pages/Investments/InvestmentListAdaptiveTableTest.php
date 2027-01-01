<?php

use App\Models\Investment;
use App\Models\User;

it('moves the data of hidden columns under the name and the value as the table gets narrower', function () {
    $user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($user);
    $investment = Investment::factory()->withUser($user)->create([
        'active' => false,
        'name' => 'Example Global Aggregate Bond Index Fund Accumulating EUR <b>Hedged</b>',
        'symbol' => 'EGBF',
    ]);
    // A name without a place to break must not widen the narrow table
    Investment::factory()->withUser($user)->create(['active' => false, 'name' => str_repeat('Unbroken', 10)]);

    $page = visit(route('investments.index'))->resize(1920, 1080);
    $page->click('label[for="table_filter_active_no"]');
    $this->waitUntil($page, "window.investments?.some(row => row.id === {$investment->id})", 20000);

    $waitForSize = fn (string $size) => $this->waitUntil($page, "document.querySelector('.adaptive-table').dataset.tableSize === '{$size}'");
    $headers = "[...document.querySelectorAll('.dt-scroll-head th')].map(th => th.textContent.trim()).join()";
    $row = "[...document.querySelectorAll('#investmentSummary tbody tr')].find(tr => tr.textContent.includes('Example Global')).innerText";
    // The header is a table of its own: its columns have to stay in line with those of the body
    $aligned = "[...document.querySelectorAll('.dt-scroll-head th')].every((th, i) => Math.abs(th.offsetWidth - document.querySelector('#investmentSummary tbody tr').cells[i].offsetWidth) <= 1)";

    // All columns, without the details
    $waitForSize('full');
    $page->assertScript($headers, 'Name,Active,Group,Symbol,ISIN number,Quantity,Latest price,Value,Actions')
        ->assertScript("{$row}.includes('·')", false)
        ->assertScript("{$row}.includes('<b>Hedged</b>')", true)
        ->assertScript($aligned, true);

    // Group and symbol move under the name
    $page->resize(1366, 768);
    $waitForSize('medium');
    $page->assertScript($headers, 'Name,Active,Quantity,Latest price,Value,Actions')
        ->assertScript("{$row}.includes('· EGBF')", true)
        ->assertScript("{$row}.includes('×') || {$row}.includes('Inactive')", false)
        ->assertScript($aligned, true);

    // Two lines per investment, without horizontal scrolling
    $page->resize(390, 844);
    $waitForSize('narrow');
    $page->assertScript($headers, 'Name,Value,Actions')
        ->assertScript("{$row}.includes('· EGBF') && {$row}.includes('Inactive')", true)
        ->assertScript($aligned, true)
        ->assertScript("(() => { const body = document.querySelector('.dt-scroll-body'); return body.scrollWidth <= body.clientWidth; })()", true);

    // Hidden columns are still searched, and return with the space
    $page->type('#mobileSearch', 'EGBF');
    $this->waitUntil($page, "document.querySelectorAll('#investmentSummary tbody tr').length === 1");
    $page->resize(1920, 1080);
    $waitForSize('full');
    $page->assertScript($headers, 'Name,Active,Group,Symbol,ISIN number,Quantity,Latest price,Value,Actions')
        ->assertScript($aligned, true)
        ->assertNoJavaScriptErrors();
});

it('toggles the active flag with the switch of the table, and with the row menu on a phone', function () {
    $user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($user);
    $investment = Investment::factory()->withUser($user)->create(['active' => true, 'name' => 'Toggled fund']);

    $page = visit(route('investments.index'))->resize(1366, 768);
    $page->click('label[for="table_filter_active_any"]');
    $hasState = fn (string $active) => "window.investments?.some(row => row.id === {$investment->id} && row.active === {$active})";
    $this->waitUntil($page, $hasState('true'), 20000);
    $page->type('#table_filter_search_text', 'Toggled fund');
    $this->waitUntil($page, "document.querySelectorAll('#investmentSummary tbody tr').length === 1");

    $page->click('#investmentSummary td.activeIcon > i.fa-toggle-on');
    $this->waitUntil($page, $hasState('false') . " && document.querySelector('#investmentSummary td.activeIcon > i.fa-toggle-off')", 20000);
    expect($investment->fresh()->active)->toBeFalse();

    // The switch is hidden on a phone: a badge shows the state, the menu changes it
    $page->resize(390, 844);
    $this->waitUntil($page, "document.querySelector('.adaptive-table').dataset.tableSize === 'narrow'");
    $page->click('#investmentSummary .hover-icon');
    $page->click('Set as active');
    $this->waitUntil($page, $hasState('true') . " && !document.querySelector('#investmentSummary .adaptive-badge-narrow')", 20000);
    expect($investment->fresh()->active)->toBeTrue();
    $page->assertNoJavaScriptErrors();
});
