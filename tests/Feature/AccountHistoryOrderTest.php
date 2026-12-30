<?php

use App\Models\AccountEntity;
use App\Models\AccountGroup;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Investment;
use App\Models\InvestmentGroup;
use App\Models\Transaction;
use App\Models\TransactionDetailStandard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Laracasts\Utilities\JavaScript\JavaScriptFacade;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['end_date' => '2030-12-31']);
    $currency = Currency::factory()->for($this->user)->create(['base' => true]);
    AccountGroup::factory()->for($this->user)->create();
    InvestmentGroup::factory()->for($this->user)->create();
    Category::factory()->for($this->user)->create();

    [$this->account, $this->otherAccount] = AccountEntity::factory()->count(2)
        ->asAccount($this->user, ['currency_id' => $currency->id, 'opening_balance' => 0])
        ->create();
    $this->payee = AccountEntity::factory()->asPayee($this->user)->create();
    $this->investment = Investment::factory()->withUser($this->user)->create(['currency_id' => $currency->id]);

    $this->standard = function (string $state, AccountEntity $from, AccountEntity $to, string $date, int $amount): Transaction {
        $config = TransactionDetailStandard::factory()->create([
            'account_from_id' => $from->id,
            'account_to_id' => $to->id,
            'amount_from' => $amount,
            'amount_to' => $amount,
        ]);
        $transaction = Transaction::factory()->{$state}($this->user)->create([
            'config_id' => $config->id,
            'date' => $date,
        ]);
        // The factory replaces the amounts with the random total of the generated items
        $config->fresh()->update(['amount_from' => $amount, 'amount_to' => $amount]);

        return $transaction;
    };

    // The rows passed to the history table, without the opening balance row
    $this->historyRows = function (?string $withForecast = null): Collection {
        $payload = [];
        JavaScriptFacade::shouldReceive('put')->andReturnUsing(function (array $data) use (&$payload) {
            $payload = array_merge($payload, $data);
        });

        $this->actingAs($this->user)
            ->get(route('account.history', ['account' => $this->account, 'withForecast' => $withForecast]))
            ->assertOk();

        return collect(json_decode(json_encode($payload['transactionData']), true))->skip(1)->values();
    };
});

it('lists the transactions increasing the balance first within a day', function () {
    $day = '2024-05-10';
    $investmentConfig = [
        'account_id' => $this->account->id,
        'investment_id' => $this->investment->id,
        'commission' => 0,
        'tax' => 0,
    ];
    $trade = $investmentConfig + ['price' => 10, 'quantity' => 1];

    // Decreases are recorded first, so the order can't come from the IDs
    ($this->standard)('withdrawal', $this->account, $this->payee, $day, 10);
    ($this->standard)('transfer', $this->account, $this->otherAccount, $day, 10);
    Transaction::factory()->buy($this->user, $trade)->create(['date' => $day]);
    ($this->standard)('deposit', $this->payee, $this->account, $day, 10);
    ($this->standard)('transfer', $this->otherAccount, $this->account, $day, 10);
    Transaction::factory()->sell($this->user, $trade)->create(['date' => $day]);
    Transaction::factory()->dividend($this->user, $investmentConfig + ['dividend' => 10])->create(['date' => $day]);
    // The date still comes first
    ($this->standard)('deposit', $this->payee, $this->account, '2024-05-11', 10);

    $rows = ($this->historyRows)();

    expect($rows->pluck('transactionOperator')->all())->toBe([1, 1, 1, 1, -1, -1, -1, 1])
        ->and($rows->take(4)->pluck('transaction_type')->sort()->values()->all())->toBe(['deposit', 'dividend', 'sell', 'transfer'])
        ->and($rows->pluck('running_total')->map(fn ($total) => (int) $total)->all())->toBe([10, 20, 30, 40, 30, 20, 10, 20]);
});

it('applies the same order to forecasted transactions', function () {
    $schedule = ($this->standard)('withdrawal_schedule', $this->account, $this->payee, '2030-05-10', 10);
    $schedule->update(['date' => null]);
    $schedule->transactionSchedule->update([
        'start_date' => '2030-05-10',
        'next_date' => '2030-05-10',
        'frequency' => 'MONTHLY',
        'interval' => 1,
        'count' => 1,
        'end_date' => null,
    ]);
    ($this->standard)('transfer', $this->otherAccount, $this->account, '2030-05-10', 10);

    $rows = ($this->historyRows)('withForecast');

    expect($rows->pluck('transaction_type')->all())->toBe(['transfer', 'withdrawal'])
        ->and($rows->pluck('running_total')->map(fn ($total) => (int) $total)->all())->toBe([10, 0]);
});
