<?php

use App\Models\Currency;
use App\Models\Transaction;
use App\Models\User;

it('shows the details of a scheduled investment transaction in the schedule list', function (string $type, array $details, string $label, string $amount) {
    $user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($user);

    /** @var Transaction $transaction */
    $transaction = Transaction::factory()
        ->for($user)
        ->{$type}($user, [
            'account_id' => $user->accounts()->where('name', 'Investment account USD')->firstOrFail()->id,
            'investment_id' => $user->investments()->where('name', 'Test investment USD')->firstOrFail()->id,
            ...$details,
        ])
        ->create([
            'comment' => 'Test comment',
            'reconciled' => false,
            'schedule' => true,
            // Normally set by the created event of the model
            'currency_id' => Currency::where('iso_code', 'USD')->where('user_id', $user->id)->firstOrFail()->id,
        ]);

    $page = visit(route('report.schedules'));
    $row = "#table tbody tr[data-id=\"{$transaction->id}\"][data-row-type=\"schedule\"]";
    $this->waitUntil($page, "document.querySelector('{$row}')");

    // Payee or investment, category or investment transaction type, amount
    $page->assertSeeIn("{$row} td:nth-child(7)", 'Test investment USD (TIUSD)')
        ->assertSeeIn("{$row} td:nth-child(8)", $label)
        ->assertSeeIn("{$row} td:nth-child(9)", $amount)
        ->assertNoJavaScriptErrors();
})->with([
    // 2000 * 100 + 300 + 200
    'buy' => ['buy', ['quantity' => 2000, 'price' => 100, 'commission' => 300, 'tax' => 200, 'dividend' => null], 'Buy', '- $200,500'],
    // 2000 * 100 - 300 - 200
    'sell' => ['sell', ['quantity' => 2000, 'price' => 100, 'commission' => 300, 'tax' => 200, 'dividend' => null], 'Sell', '+ $199,500'],
    // 10000 - 400 - 300
    'dividend' => ['dividend', ['quantity' => null, 'price' => null, 'commission' => 400, 'tax' => 300, 'dividend' => 10000], 'Dividend', '+ $9,300'],
])->group('critical');
