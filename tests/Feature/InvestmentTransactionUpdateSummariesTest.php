<?php

use App\Enums\TransactionType;
use App\Events\TransactionUpdated;
use App\Jobs\CalculateAccountMonthlySummary;
use App\Listeners\ProcessTransactionUpdated;
use App\Models\AccountEntity;
use App\Models\AccountMonthlySummary;
use App\Models\Currency;
use App\Models\Investment;
use App\Models\InvestmentGroup;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo('2026-06-15');

    $this->user = User::factory()->create(['end_date' => '2026-12-31']);
    $this->currency = Currency::factory()->for($this->user)->create();
    $this->group = InvestmentGroup::factory()->for($this->user)->create();
    $this->investment = Investment::factory()->for($this->user)->create([
        'currency_id' => $this->currency->id,
        'investment_group_id' => $this->group->id,
    ]);
    [$this->account, $this->otherAccount] = AccountEntity::factory()->count(2)->asAccount($this->user, [
        'currency_id' => $this->currency->id,
    ])->create();

    $buy = fn (string $date): Transaction => Transaction::factory()->buy($this->user, [
        'account_id' => $this->account->id,
        'investment_id' => $this->investment->id,
        'price' => 10,
        'quantity' => 5,
        'commission' => 0,
        'tax' => 0,
    ])->create(['date' => $date]);

    $buy('2025-11-10');
    $this->transaction = $buy('2026-02-10');
    $this->transaction->load('config.account');

    foreach (Transaction::all() as $transaction) {
        (new ProcessTransactionUpdated())->handle(new TransactionUpdated($transaction, ['config' => []]));
    }
    rebuildSummaries($this);
    $this->transaction->refresh()->load('config.account');
});

function rebuildSummaries($test): void
{
    foreach ([$test->account, $test->otherAccount] as $account) {
        Artisan::call('app:cache:account-monthly-summaries', ['accountEntityId' => $account->id]);
    }
}

function summaryRows(): array
{
    return DB::table('account_monthly_summaries')
        ->orderBy('account_entity_id')->orderBy('transaction_type')->orderBy('data_type')->orderBy('date')->orderBy('flow')
        ->get(['account_entity_id', 'transaction_type', 'data_type', 'date', 'flow', 'amount'])
        ->map(fn ($row) => (array) $row)
        ->all();
}

it('leaves the same summaries as a full rebuild', function (array $transaction, array $config, bool $moveAccount, bool $earliest = false) {
    if ($earliest) {
        $this->transaction = Transaction::with('config.account')->whereDate('date', '2025-11-10')->sole();
    }
    if ($moveAccount) {
        $config['account_id'] = $this->otherAccount->id;
    }

    $before = summaryRows();
    $changes = [];
    $this->transaction->fill($transaction);
    foreach (array_keys($this->transaction->getDirty()) as $key) {
        $changes['transaction'][$key] = $this->transaction->getOriginal($key);
    }
    $this->transaction->config->fill($config);
    foreach (array_keys($this->transaction->config->getDirty()) as $key) {
        $changes['config'][$key] = $this->transaction->config->getOriginal($key);
    }
    $this->transaction->push();

    event(new TransactionUpdated($this->transaction, $changes));

    $incremental = summaryRows();
    rebuildSummaries($this);

    expect($incremental)->not->toEqual($before)
        ->and($incremental)->toEqual(summaryRows());
})->with([
    'later date' => [['date' => '2026-04-20'], [], false],
    'earlier date, before every other transaction' => [['date' => '2025-08-20'], [], false],
    'type' => [['transaction_type' => TransactionType::SELL], [], false],
    'quantity' => [[], ['quantity' => 7], false],
    'account' => [[], [], true],
    'account and date' => [['date' => '2026-04-20'], [], true],
    'later date of the earliest transaction' => [['date' => '2026-04-20'], [], false, true],
    'account of the earliest transaction' => [[], [], true, true],
]);

it('recalculates the investment value only from the first affected month', function () {
    $oldRow = fn () => AccountMonthlySummary::where('account_entity_id', $this->account->id)
        ->where('transaction_type', 'investment_value')->where('data_type', 'fact')
        ->whereDate('date', '2025-12-01')->sole()->id;
    $id = $oldRow();

    event(new TransactionUpdated($this->transaction, ['config' => ['quantity' => 4]]));

    expect($oldRow())->toBe($id);
});

it('does not recalculate anything when only the comment changes', function () {
    Bus::fake();

    (new ProcessTransactionUpdated())->handle(new TransactionUpdated($this->transaction, ['transaction' => ['comment' => 'old']]));

    Bus::assertNothingBatched();
    Bus::assertNotDispatched(CalculateAccountMonthlySummary::class);
});
