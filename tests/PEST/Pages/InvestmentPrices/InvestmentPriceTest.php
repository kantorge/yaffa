<?php

use App\Models\Investment;
use App\Models\InvestmentPrice;
use App\Models\User;

it('adds, edits and deletes an investment price', function () {
    $user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($user);
    $investment = Investment::factory()->for($user)->create();

    $table = '#table-investment-prices';
    $modalOpen = "document.querySelector('#investmentPriceModal.show')";
    $modalClosed = "getComputedStyle(document.querySelector('#investmentPriceModal')).display === 'none'";
    $prices = fn () => InvestmentPrice::where('investment_id', $investment->id)->get();

    $page = visit(route('investment-price.list', $investment));
    $this->waitForTableRowCount($page, $table, 0);

    // Add
    $page->click('button.btn-primary.add-investment-price-button');
    $this->waitUntil($page, $modalOpen);
    $page->type('#priceDate', now()->format('Y-m-d'))
        ->type('#priceValue', '100')
        ->click('#priceSubmit');
    $this->waitUntil($page, $modalClosed);
    $this->waitUntil($page, "document.querySelector('.toast-container .toast.bg-success')");
    $this->waitForTableRowCount($page, $table, 1);
    $this->waitForTextIn($page, "{$table} tbody", '100');
    expect($prices())->toHaveCount(1)
        ->and($prices()->first()->date->format('Y-m-d'))->toBe(now()->format('Y-m-d'));

    // Edit. The toast of the previous step can still be visible, so wait for the new price instead.
    $page->click("{$table} button.edit-price");
    $this->waitUntil($page, $modalOpen);
    $page->type('#priceValue', '200')
        ->click('#priceSubmit');
    $this->waitUntil($page, $modalClosed);
    $this->waitForTextIn($page, "{$table} tbody", '200');
    $this->waitForTableRowCount($page, $table, 1);
    expect($prices())->toHaveCount(1);

    // Delete
    $page->click("{$table} button.delete-price");
    $this->confirmSwal($page);
    $this->waitForTableRowCount($page, $table, 0);
    expect($prices())->toBeEmpty();

    $page->assertNoJavaScriptErrors();
})->group('critical');
