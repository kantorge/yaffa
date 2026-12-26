<?php

use App\Models\AccountEntity;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['language' => 'en']);
    $this->actingAs($this->user);
    $account = AccountEntity::factory()->asAccount($this->user)->create(['active' => true])->id;
    $payee = AccountEntity::factory()->asPayee($this->user)->create(['active' => true])->id;
    $this->category = Category::factory()->for($this->user)->create(['active' => true])->id;

    $this->payload = fn (string $type, array $itemAmounts, array $extra = []) => $extra + [
        'action' => 'create',
        'transaction_type' => $type,
        'config_type' => 'standard',
        'date' => '2026-03-01',
        'reconciled' => false,
        'schedule' => false,
        'config' => [
            'account_from_id' => $type === 'withdrawal' ? $account : $payee,
            'account_to_id' => $type === 'withdrawal' ? $payee : $account,
            'amount_from' => 0.3,
            'amount_to' => 0.3,
        ],
        'items' => array_map(fn ($amount) => ['amount' => $amount, 'category_id' => $this->category], $itemAmounts),
    ];
});

it('rejects items that add up to more than the total', function (string $type) {
    $this->postJson(route('api.v1.transactions.store-standard'), ($this->payload)($type, [0.2, 0.1001]))
        ->assertUnprocessable()
        ->assertOnlyJsonValidationErrors(['items' => 'The items add up to more than the total amount.']);

    expect(Transaction::count())->toBe(0);
})->with(['withdrawal', 'deposit']);

it('counts the remainder of the payee default category', function () {
    $remainder = fn (float $amount) => ['remaining_payee_default_amount' => $amount, 'remaining_payee_default_category_id' => $this->category];

    $this->postJson(route('api.v1.transactions.store-standard'), ($this->payload)('withdrawal', [0.2], $remainder(0.2)))
        ->assertOnlyJsonValidationErrors('items');
    $this->postJson(route('api.v1.transactions.store-standard'), ($this->payload)('withdrawal', [0.2], $remainder(0.1)))
        ->assertOk();
});

it('accepts items up to the total', function (array $items) {
    $this->postJson(route('api.v1.transactions.store-standard'), ($this->payload)('withdrawal', $items))->assertOk();
})->with([
    'none' => [[]],
    'less' => [[0.1]],
    'exactly, without a floating point error' => [[0.1, 0.2]],
]);

it('rejects an update that allocates more than the total', function () {
    $id = $this->postJson(route('api.v1.transactions.store-standard'), ($this->payload)('withdrawal', [0.3]))->json('transaction.id');

    $this->patchJson(route('api.v1.transactions.update-standard', $id), ($this->payload)('withdrawal', [0.3, 0.1], ['action' => 'edit', 'id' => $id]))
        ->assertOnlyJsonValidationErrors('items');
    expect(Transaction::find($id)->transactionItems()->count())->toBe(1);
});

it('leaves a malformed item amount to its own rule', function () {
    $this->postJson(route('api.v1.transactions.store-standard'), ($this->payload)('withdrawal', ['abc', 5]))
        ->assertOnlyJsonValidationErrors('items.0.amount');
});

it('rejects an amount in exponent notation by its own rule, without calculating with it', function (string $field, string $amount) {
    $payload = ($this->payload)('withdrawal', [0.1], ['remaining_payee_default_category_id' => $this->category]);
    data_set($payload, $field, $amount);

    $response = $this->postJson(route('api.v1.transactions.store-standard'), $payload)->assertUnprocessable();

    expect($response->json('errors'))->toHaveKey($field)->not->toHaveKey('items');
})->with(['items.0.amount', 'config.amount_from', 'remaining_payee_default_amount'])
    ->with(['small exponent' => '1e1', 'huge exponent' => '1e1000000000', 'huge negative exponent' => '1e-1000000000']);

it('checks the remainder at the precision it is stored with', function (float|string $remainder, bool $fits) {
    $response = $this->postJson(route('api.v1.transactions.store-standard'), ($this->payload)('withdrawal', [0.2], [
        'remaining_payee_default_amount' => $remainder,
        'remaining_payee_default_category_id' => $this->category,
    ]));

    if (! $fits) {
        $response->assertOnlyJsonValidationErrors('items');

        return;
    }

    $response->assertOk();
    $stored = DB::table('transaction_items')->where('transaction_id', $response->json('transaction.id'))->sum('amount');
    expect((float) $stored)->toBeLessThanOrEqual(0.3);
})->with([
    'rounded down to the total' => [0.10004, true],
    'the same as a string' => ['0.10004', true],
    'a float PHP writes with an exponent' => [0.00001, true],
    'rounded up over the total' => [0.10005, false],
]);

it('keeps the total and the items of the last update when another one is saved just before it', function () {
    $id = $this->postJson(route('api.v1.transactions.store-standard'), ($this->payload)('withdrawal', [0.3]))->json('transaction.id');

    // The other request commits a lower total after this one has read the transaction, but before it gets the lock
    $overlapped = false;
    DB::connection()->beforeExecuting(function (string $query) use (&$overlapped, $id) {
        if (! $overlapped && str_contains($query, 'for update')) {
            $overlapped = true;
            DB::table('transaction_details_standard')
                ->where('id', DB::table('transactions')->where('id', $id)->value('config_id'))
                ->update(['amount_from' => 0.1, 'amount_to' => 0.1]);
            DB::table('transaction_items')->where('transaction_id', $id)->update(['amount' => 0.1]);
        }
    });

    $this->patchJson(route('api.v1.transactions.update-standard', $id), ($this->payload)('withdrawal', [0.2, 0.1], ['action' => 'edit', 'id' => $id]))
        ->assertOk();

    $transaction = Transaction::with('config')->find($id);
    expect($overlapped)->toBeTrue()
        ->and((float) $transaction->config->getRawOriginal('amount_from'))->toBe(0.3)
        ->and((float) DB::table('transaction_items')->where('transaction_id', $id)->sum('amount'))->toBe(0.3);
});
