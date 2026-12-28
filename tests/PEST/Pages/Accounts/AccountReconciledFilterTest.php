<?php

use App\Models\AccountEntity;
use App\Models\Transaction;
use App\Models\TransactionDetailStandard;
use App\Models\User;

/*
 * "Unreconciled" contains "reconciled" (as "No conciliado" contains "conciliado"), so the filter has to match exactly.
 */
it('shows only the transactions with the selected reconciled state', function (string $route, string $language) {
    $user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $user->update(['language' => $language]);
    $this->actingAs($user);

    $account = AccountEntity::where('name', 'Wallet')->where('user_id', $user->id)->firstOrFail();
    $payee = AccountEntity::where('config_type', 'payee')->where('user_id', $user->id)->firstOrFail();
    foreach ([true, false] as $reconciled) {
        Transaction::factory()
            ->for($user)
            ->withdrawal($user)
            ->create([
                'date' => now()->subDay(),
                'reconciled' => $reconciled,
                'config_id' => TransactionDetailStandard::factory()->withdrawal($user)->create([
                    'account_from_id' => $account->id,
                    'account_to_id' => $payee->id,
                ]),
            ]);
    }

    $url = $route === 'account.history'
        ? route($route, ['account' => $account->id])
        : route($route, ['account_entity' => $account->id, 'date_from' => now()->subWeek()->toDateString(), 'date_to' => now()->toDateString()]);
    $page = visit($url);

    $count = fn (string $state) => "document.querySelectorAll('#historyTable i.reconcile[data-reconciled=\"{$state}\"]').length";
    $choose = fn (int $index) => $page->script("() => document.querySelectorAll('input[name=reconciled]')[{$index}].click()");
    $this->waitUntil($page, "{$count('true')} > 0 && {$count('false')} > 0", 30_000);

    $choose(0);
    $this->waitUntil($page, "{$count('true')} > 0 && {$count('false')} === 0");

    $choose(2);
    $this->waitUntil($page, "{$count('true')} === 0 && {$count('false')} > 0");

    $choose(1);
    $this->waitUntil($page, "{$count('true')} > 0 && {$count('false')} > 0");
})->with(['account-entity.show', 'account.history'])->with(['en', 'es']);
