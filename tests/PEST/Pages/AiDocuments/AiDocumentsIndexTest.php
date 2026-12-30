<?php

use App\Models\AiDocument;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create(['language' => 'en', 'email_verified_at' => now()]);
    $this->actingAs($this->user);
});

it('applies the date preset of the URL', function () {
    AiDocument::factory()->for($this->user)->create(['created_at' => now()]);

    $page = visit(route('ai-documents.index', ['date_preset' => 'previous7Days']));

    $this->waitUntil($page, "document.querySelector('#ai-document-table') && document.querySelector('#aiDocumentDatePresets')?.value === 'previous7Days'");
    $page->assertNoJavaScriptErrors();
})->group('extended');

it('applies the date range of the URL, without a preset', function () {
    $date = now()->addYear();
    $from = $date->copy()->subDay()->format('Y-m-d');
    $to = $date->copy()->addDay()->format('Y-m-d');
    AiDocument::factory()->for($this->user)->create(['created_at' => $date]);

    $page = visit(route('ai-documents.index', ['date_from' => $from, 'date_to' => $to]));

    $this->waitUntil($page, "document.querySelector('#ai-document-table') && document.querySelector('#aiDocumentDate_from')?.value === '{$from}'");
    $page->assertValue('#aiDocumentDate_to', $to)
        ->assertValue('#aiDocumentDatePresets', 'none')
        ->assertNoJavaScriptErrors();
})->group('extended');

it('filters the documents when the date range changes', function () {
    // The table only shows open documents by default, and the status of the factory is random
    $inRange = AiDocument::factory()->for($this->user)->create(['status' => 'ready_for_review', 'created_at' => now()]);
    $outOfRange = AiDocument::factory()->for($this->user)->create(['status' => 'ready_for_review', 'created_at' => now()->subDays(10)]);
    $link = fn (AiDocument $document) => "document.querySelector('#ai-document-table a[href$=\"" . route('ai-documents.show', $document, false) . "\"]')";

    $page = visit(route('ai-documents.index'));
    $this->waitUntil($page, "{$link($inRange)} && {$link($outOfRange)}");

    $page->type('#aiDocumentDate_from', now()->subDay()->format('Y-m-d'))
        ->type('#aiDocumentDate_to', now()->format('Y-m-d'));

    $this->waitUntil($page, "!{$link($outOfRange)} && {$link($inRange)}");
    $page->assertValue('#aiDocumentDate_from', now()->subDay()->format('Y-m-d'))
        ->assertValue('#aiDocumentDate_to', now()->format('Y-m-d'))
        ->assertNoJavaScriptErrors();
})->group('extended');
