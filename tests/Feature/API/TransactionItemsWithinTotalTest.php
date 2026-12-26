<?php

use App\Models\AccountEntity;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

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
