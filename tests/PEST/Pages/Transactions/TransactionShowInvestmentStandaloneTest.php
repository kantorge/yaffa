<?php

use App\Models\User;
use App\Models\Transaction;

const SHOW_INVESTMENT_READY = "document.querySelector('#transactionShowInvestment')";

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($this->user);

    $this->assets = [
        'account_id' => $this->user->accounts()->where('name', 'Investment account USD')->firstOrFail()->id,
        'investment_id' => $this->user->investments()->where('name', 'Test investment USD')->firstOrFail()->id,
    ];
    $this->buyDetails = [
        ...$this->assets,
        'price' => 1.23456,
        'quantity' => 2.34567,
        'commission' => 3.45678,
        'tax' => 4.56789,
    ];
});

it('shows the details of a buy transaction', function () {
    $transaction = Transaction::factory()
        ->for($this->user)
        ->buy($this->user, $this->buyDetails)
        ->create(['comment' => 'Test comment', 'reconciled' => true]);

    $page = visit(route('transaction.open', ['transaction' => $transaction->id, 'action' => 'show']));
    $this->waitUntil($page, SHOW_INVESTMENT_READY);

    $page->assertSeeIn('[dusk="label-transaction-type"]', 'Buy')
        ->assertSeeIn('[dusk="label-investment-name"]', 'Test investment USD')
        ->assertSeeIn('[dusk="label-account-name"]', 'Investment account USD')
        // Rounded to 4 decimals
        ->assertSeeIn('[dusk="label-quantity"]', '2.3457')
        // In the currency of the account, formatted for the locale of the user
        ->assertSeeIn('[dusk="label-price"]', '$1.23')
        ->assertSeeIn('[dusk="label-dividend"]', 'Not set')
        ->assertPresent('[dusk="action-bar"]')
        // Only for the quick view
        ->assertMissing('[dusk="button-action-bar-close"]')
        ->assertMissing('[dusk="button-action-bar-open"]')
        // Only for schedules
        ->assertMissing('[dusk="button-action-bar-skip"]')
        ->assertMissing('[dusk="button-action-bar-enter-instance"]')
        ->assertNoJavaScriptErrors();
})->group('critical');

it('shows the details of a dividend transaction', function () {
    $transaction = Transaction::factory()
        ->for($this->user)
        ->dividend($this->user, [
            ...$this->assets,
            'quantity' => null,
            'price' => null,
            'dividend' => 100,
            'tax' => 20,
            'commission' => 10,
        ])
        ->create();

    $page = visit(route('transaction.open', ['transaction' => $transaction->id, 'action' => 'show']));
    $this->waitUntil($page, SHOW_INVESTMENT_READY);

    $page->assertSeeIn('[dusk="label-transaction-type"]', 'Dividend')
        ->assertSeeIn('[dusk="label-investment-name"]', 'Test investment USD')
        ->assertSeeIn('[dusk="label-account-name"]', 'Investment account USD')
        ->assertSeeIn('[dusk="label-quantity"]', 'Not set')
        ->assertSeeIn('[dusk="label-price"]', 'Not set')
        ->assertSeeIn('[dusk="label-dividend"]', '100')
        ->assertPresent('[dusk="action-bar"]')
        ->assertNoJavaScriptErrors();
})->group('critical');

it('offers to skip or enter an instance of a scheduled investment transaction', function () {
    $transaction = Transaction::factory()
        ->for($this->user)
        ->buy($this->user, $this->buyDetails)
        ->create(['date' => null, 'comment' => 'Test comment', 'reconciled' => false, 'schedule' => true]);

    $page = visit(route('transaction.open', ['transaction' => $transaction->id, 'action' => 'show']));
    $this->waitUntil($page, SHOW_INVESTMENT_READY);

    $page->assertPresent('[dusk="action-bar"]')
        ->assertPresent('[dusk="button-action-bar-skip"]')
        ->assertPresent('[dusk="button-action-bar-enter-instance"]')
        ->assertNoJavaScriptErrors();
})->group('critical');
