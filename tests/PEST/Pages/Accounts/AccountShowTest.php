<?php

use App\Enums\TransactionType;
use App\Models\Transaction;
use App\Models\TransactionDetailInvestment;
use App\Models\TransactionDetailStandard;
use App\Models\User;

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($this->user);
});

it('shows standard transactions of the account history in the currency of the account', function () {
    $accountEur = $this->user->accounts()->where('name', 'Cash account EUR')->firstOrFail();
    $accountUsd = $this->user->accounts()->where('name', 'Cash account USD')->firstOrFail();
    $wallet = $this->user->accounts()->where('name', 'Wallet')->firstOrFail();
    $payee = $this->user->payees()->firstOrFail();

    // Far in the future, where the demo data has no transactions
    $date = now()->addYears(10)->format('Y-m-d');

    foreach ([
        [TransactionType::WITHDRAWAL, $accountEur, 1.11, $payee, 1.11],
        [TransactionType::DEPOSIT, $payee, 2, $accountEur, 2],
        [TransactionType::TRANSFER, $wallet, 3, $accountEur, 3],
        // 4 USD arrive as 5 EUR
        [TransactionType::TRANSFER, $accountUsd, 4, $accountEur, 5],
    ] as [$type, $from, $amountFrom, $to, $amountTo]) {
        // make() and save() instead of create(), to avoid the factory's afterCreating callback
        Transaction::factory()
            ->for($this->user)
            ->for(TransactionDetailStandard::factory()->create([
                'account_from_id' => $from->id,
                'amount_from' => $amountFrom,
                'account_to_id' => $to->id,
                'amount_to' => $amountTo,
            ]), 'config')
            ->make([
                'date' => $date,
                'config_type' => 'standard',
                'comment' => null,
                'transaction_type' => $type->value,
            ])
            ->save();
    }

    $page = visit(route('account-entity.show', [
        'account_entity' => $accountEur->id,
        'date_from' => $date,
        'date_to' => $date,
    ]));

    $this->waitForTableRowCount($page, '#historyTable', 4);
    $page->assertSeeIn('#historyTable tbody', '€1.11')
        ->assertSeeIn('#historyTable tbody', '€2')
        ->assertSeeIn('#historyTable tbody', '€3')
        ->assertSeeIn('#historyTable tbody', '€5')
        ->assertNoJavaScriptErrors();
})->group('critical');

it('shows the cash flow value of investment transactions in the account history', function () {
    $account = $this->user->accounts()->where('name', 'Investment account USD')->firstOrFail();
    $investment = $this->user->investments()->where('name', 'Test investment USD')->firstOrFail();

    // Far in the future, where the demo data has no transactions
    $date = now()->addYears(10)->format('Y-m-d');

    $empty = ['quantity' => null, 'price' => null, 'commission' => null, 'tax' => null, 'dividend' => null];
    foreach ([
        [TransactionType::BUY, '-1150', ['quantity' => 10, 'price' => 100, 'commission' => 100, 'tax' => 50]],
        [TransactionType::ADD_SHARES, '0', ['quantity' => 5]],
        [TransactionType::DIVIDEND, '100', ['dividend' => 100]],
        [TransactionType::SELL, '300', ['quantity' => 3, 'price' => 150, 'commission' => 100, 'tax' => 50]],
    ] as [$type, $cashflowValue, $details]) {
        // make() and save() instead of create(), to avoid the factory's afterCreating callback
        Transaction::factory()
            ->for($this->user)
            ->for(TransactionDetailInvestment::factory()->create([
                'account_id' => $account->id,
                'investment_id' => $investment->id,
                ...$empty,
                ...$details,
            ]), 'config')
            ->make([
                'date' => $date,
                'config_type' => 'investment',
                'comment' => null,
                'transaction_type' => $type->value,
                // The application calculates this when it saves a transaction
                'cashflow_value' => $cashflowValue,
            ])
            ->save();
    }

    $page = visit(route('account-entity.show', [
        'account_entity' => $account->id,
        'date_from' => $date,
        'date_to' => $date,
    ]));

    $this->waitForTableRowCount($page, '#historyTable', 4);
    $page->assertSeeIn('#historyTable tbody', '-$1,150')
        ->assertSeeIn('#historyTable tbody', '$0')
        ->assertSeeIn('#historyTable tbody', '$100')
        ->assertSeeIn('#historyTable tbody', '$300')
        ->assertNoJavaScriptErrors();
})->group('critical');

it('reloads the account history for a new date range with the update button', function () {
    $account = $this->user->accounts()->where('name', 'Cash account EUR')->firstOrFail();
    $date = now()->addDays(10);

    $transaction = Transaction::factory()
        ->for($this->user)
        ->for(TransactionDetailStandard::factory()->create([
            'amount_from' => 100,
            'amount_to' => 100,
            'account_from_id' => $account->id,
            'account_to_id' => $this->user->payees()->firstOrFail()->id,
        ]), 'config')
        ->create([
            'date' => $date->format('Y-m-d'),
            'config_type' => 'standard',
            'comment' => null,
            'transaction_type' => TransactionType::WITHDRAWAL->value,
        ]);

    $page = visit(route('account-entity.show', ['account_entity' => $account->id]));
    $this->waitUntil($page, "$.fn.dataTable?.isDataTable('#historyTable') && document.querySelector('#accountDateUpdate')");

    $page->type('#accountDate_from', $date->copy()->subDay()->format('Y-m-d'))
        ->type('#accountDate_to', $date->copy()->addDay()->format('Y-m-d'))
        ->click('#accountDateUpdate');

    $this->waitUntil($page, "document.querySelector('#historyTable tbody tr[data-id=\"{$transaction->id}\"]')");
    $page->assertNoJavaScriptErrors();
})->group('critical');
