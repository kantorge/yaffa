<?php

use App\Models\Transaction;
use App\Models\User;

it('opens the quick view of an investment transaction from the transaction list', function () {
    $user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($user);

    $transaction = Transaction::factory()
        ->for($user)
        ->buy($user, [
            'account_id' => $user->accounts()->where('name', 'Investment account USD')->firstOrFail()->id,
            'investment_id' => $user->investments()->where('name', 'Test investment USD')->firstOrFail()->id,
            'price' => 1.23456,
            'quantity' => 2.34567,
            'commission' => 3.45678,
            'tax' => 4.56789,
        ])
        ->create([
            'comment' => 'Test comment',
            'reconciled' => true,
            // A date without demo data
            'date' => '2000-01-01',
        ]);

    $page = visit(route('reports.transactions', ['date_from' => '2000-01-01', 'date_to' => '2000-01-01']));
    $this->waitUntil($page, "document.querySelector('#nav-transaction-list')");
    $page->click('#nav-transaction-list');

    $button = "#tab-transaction-list table button.transaction-quickview[data-id=\"{$transaction->id}\"]";
    $this->waitUntil($page, "document.querySelector('{$button}')");
    $page->click($button);

    $this->waitUntil($page, "document.querySelector('#modal-quickview.show')");
    $this->waitForTextIn($page, '#modal-quickview .modal-title', "#{$transaction->id}");
    $page->assertNoJavaScriptErrors();
})->group('critical');
