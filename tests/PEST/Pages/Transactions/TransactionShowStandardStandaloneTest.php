<?php

use App\Models\Transaction;
use App\Models\User;

it('shows the details of a standard transaction, with links to its account and payee', function () {
    $user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($user);

    $transaction = Transaction::factory()
        ->for($user)
        ->withdrawal($user)
        ->create(['comment' => 'Test comment', 'reconciled' => true]);
    $account = $transaction->config->accountFrom;
    $payee = $transaction->config->accountTo;

    $page = visit(route('transaction.open', ['transaction' => $transaction->id, 'action' => 'show']));
    $this->waitUntil($page, "document.querySelector('#transactionShowStandard')");

    $page->assertSeeIn('[dusk="label-account-from-name"]', $account->name)
        ->assertAttribute('[dusk="label-account-from-name"] a', 'href', route('account-entity.show', ['account_entity' => $account->id]))
        ->assertAttribute('[dusk="label-account-from-name"] a', 'title', 'Go to account')
        ->assertSeeIn('[dusk="label-account-to-name"]', $payee->name)
        ->assertAttribute('[dusk="label-account-to-name"] a', 'href', route('account-entity.show', ['account_entity' => $payee->id]))
        ->assertAttribute('[dusk="label-account-to-name"] a', 'title', 'Go to payee')
        ->assertPresent('[dusk="action-bar"]')
        // Only for the quick view
        ->assertMissing('[dusk="button-action-bar-close"]')
        ->assertMissing('[dusk="button-action-bar-open"]')
        // Only for schedules
        ->assertMissing('[dusk="button-action-bar-skip"]')
        ->assertMissing('[dusk="button-action-bar-enter-instance"]')
        ->assertNoJavaScriptErrors();
})->group('critical');
