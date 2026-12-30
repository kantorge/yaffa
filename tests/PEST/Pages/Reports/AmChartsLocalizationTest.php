<?php

use App\Models\User;

it('formats the budget chart numbers in the locale of the user', function () {
    $user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $user->update(['language' => 'fr', 'locale' => 'fr-FR']);
    $this->actingAs($user);

    $page = visit(route('reports.budgetchart'));
    $this->waitUntil($page, "document.querySelector('#all') && document.querySelector('#reload:not([disabled])')");
    $page->click('#all');
    $this->waitUntil($page, "document.querySelector('#reload:not([disabled])')");
    $page->click('#reload');

    $this->waitUntil($page, 'Array.isArray(window.chart?.data) && window.chart.data.length > 0', 20000);
    $this->waitUntil($page, "window.chart.numberFormatter?.intlLocales === 'fr-FR'");
    $page->assertNoJavaScriptErrors();
})->group('extended');
