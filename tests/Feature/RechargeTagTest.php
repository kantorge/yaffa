<?php

use App\Enums\CategoryTagRequirement;
use App\Models\AccountEntity;
use App\Models\AccountGroup;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Tag;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\User;
use App\Services\RechargeTagService;
use Laravel\Sanctum\Sanctum;

/**
 * Recharge categories: a category can require a tag (optionally expecting the tag's balance to net
 * to nil). Missing tags are reported, never blocked; tag balances count all standard items with the tag.
 */
function rechargeUser(): User
{
    $user = User::factory()->create();
    AccountGroup::factory()->for($user)->create();
    Currency::factory()->for($user)->create(['base' => true]);
    AccountEntity::factory()->asAccount($user)->create();
    AccountEntity::factory()->asPayee($user)->create();

    return $user;
}

/**
 * A real (non-schedule) standard transaction with exactly one item.
 *
 * @param  array<int>  $tagIds
 */
function rechargeItem(User $user, string $type, Category $category, string $amount, array $tagIds = [], bool $schedule = false, ?string $date = null, ?int $currencyId = null): TransactionItem
{
    $factory = Transaction::factory()->for($user);
    $factory = match ($type) {
        'deposit' => $factory->deposit($user),
        'transfer' => $factory->transfer($user),
        default => $factory->withdrawal($user),
    };
    // make() + save() skips the factory's afterCreating hook, which adds random items and tags
    $transaction = $factory->make(array_filter(['schedule' => $schedule ?: null, 'date' => $date, 'currency_id' => $currencyId]));
    $transaction->save();

    $item = TransactionItem::factory()->create([
        'transaction_id' => $transaction->id,
        'category_id' => $category->id,
        'amount' => $amount,
    ]);
    $item->tags()->sync($tagIds);

    return $item;
}

it('stores the tag requirement from the category form and defaults it to none', function () {
    $user = rechargeUser();

    $this->actingAs($user)
        ->post(route('categories.store'), [
            'name' => 'Work recharges',
            'active' => 1,
            'default_aggregation' => 'month',
            'tag_requirement' => 'required_nil',
        ])
        ->assertRedirect();

    $this->actingAs($user)
        ->post(route('categories.store'), [
            'name' => 'Groceries',
            'active' => 1,
            'default_aggregation' => 'month',
        ])
        ->assertRedirect();

    expect(Category::where('name', 'Work recharges')->first()->tag_requirement)
        ->toBe(CategoryTagRequirement::REQUIRED_NIL)
        ->and(Category::where('name', 'Groceries')->first()->tag_requirement)
        ->toBe(CategoryTagRequirement::NONE);
});

it('rejects an unknown tag requirement', function () {
    $user = rechargeUser();

    $this->actingAs($user)
        ->post(route('categories.store'), [
            'name' => 'Odd',
            'active' => 1,
            'default_aggregation' => 'month',
            'tag_requirement' => 'always',
        ])
        ->assertSessionHasErrors('tag_requirement');
});

it('lists only untagged real items in tag-requiring categories', function () {
    $user = rechargeUser();
    $recharge = Category::factory()->for($user)->create(['tag_requirement' => 'required']);
    $plain = Category::factory()->for($user)->create(['tag_requirement' => 'none']);
    $tag = Tag::factory()->for($user)->create();

    $untagged = rechargeItem($user, 'withdrawal', $recharge, '12.50');
    rechargeItem($user, 'withdrawal', $recharge, '5', [$tag->id]);
    rechargeItem($user, 'withdrawal', $plain, '7');
    rechargeItem($user, 'withdrawal', $recharge, '9', [], schedule: true);
    // The form has no items for transfers, and tag balances ignore them
    rechargeItem($user, 'transfer', $recharge, '11');

    $this->actingAs($user);
    $items = app(RechargeTagService::class)->untaggedItems($user);

    expect($items->pluck('id')->all())->toBe([$untagged->id]);

    $this->get(route('reports.recharges.untagged'))
        ->assertOk()
        ->assertSee('12.5');
});

it('accepts a transaction with an untagged item in a tag-requiring category through the API', function () {
    // The requirement is a reminder only: the API must never reject the transaction
    $user = rechargeUser();
    $recharge = Category::factory()->for($user)->create(['tag_requirement' => 'required_nil']);
    $account = AccountEntity::where('user_id', $user->id)->where('config_type', 'account')->firstOrFail();
    $payee = AccountEntity::where('user_id', $user->id)->where('config_type', 'payee')->firstOrFail();

    Sanctum::actingAs($user, ['*']);
    $response = $this->postJson(route('api.v1.transactions.store-standard'), [
        'action' => 'create',
        'transaction_type' => 'withdrawal',
        'config_type' => 'standard',
        'date' => now()->format('Y-m-d'),
        'reconciled' => false,
        'schedule' => false,
        'budget' => false,
        'config' => [
            'account_from_id' => $account->id,
            'account_to_id' => $payee->id,
            'amount_from' => 10,
            'amount_to' => 10,
        ],
        'items' => [
            ['amount' => 10, 'category_id' => $recharge->id, 'tags' => []],
        ],
    ]);

    $response->assertSuccessful();

    $item = TransactionItem::where('category_id', $recharge->id)->sole();
    expect($item->tags()->count())->toBe(0);

    $this->actingAs($user);
    expect(app(RechargeTagService::class)->untaggedItems($user)->pluck('id')->all())->toBe([$item->id]);
});

it('balances a tag across all standard items, settling within the tolerance', function () {
    $user = rechargeUser();
    $user->currencies()->sole()->update(['generic_decimal_precision' => 2]);
    $recharge = Category::factory()->for($user)->create(['tag_requirement' => 'required_nil']);
    $income = Category::factory()->for($user)->create(['tag_requirement' => 'none']);
    $settled = Tag::factory()->for($user)->create(['name' => 'Claim 1']);
    $open = Tag::factory()->for($user)->create(['name' => 'Claim 2']);
    $unrelated = Tag::factory()->for($user)->create(['name' => 'Holiday']);

    // Claim 1: paid 100, reimbursed 99.995 into another category -> within tolerance
    rechargeItem($user, 'withdrawal', $recharge, '100', [$settled->id]);
    rechargeItem($user, 'deposit', $income, '99.995', [$settled->id]);
    // Claim 2: paid 40, reimbursed 25
    rechargeItem($user, 'withdrawal', $recharge, '40', [$open->id]);
    rechargeItem($user, 'deposit', $recharge, '25', [$open->id]);
    // A tag never used in a claim category is not a recharge tag
    rechargeItem($user, 'withdrawal', $income, '30', [$unrelated->id]);

    $this->actingAs($user);
    $balances = app(RechargeTagService::class)->tagBalances($user)->keyBy('id');

    expect($balances->keys()->sort()->values()->all())->toBe(collect([$settled->id, $open->id])->sort()->values()->all())
        ->and($balances[$settled->id]['settled'])->toBeTrue()
        ->and($balances[$open->id]['settled'])->toBeFalse()
        ->and($balances[$open->id]['balance'])->toBe('-15.0000')
        ->and($balances[$open->id]['item_count'])->toBe(2);

    $this->get(route('reports.recharges.open'))
        ->assertOk()
        ->assertSee('Claim 2')
        ->assertSee('Claim 1');
});

it('keeps an unsettled tag listed even when it is inactive', function () {
    $user = rechargeUser();
    $recharge = Category::factory()->for($user)->create(['tag_requirement' => 'required_nil']);
    $tag = Tag::factory()->for($user)->create(['active' => false]);
    rechargeItem($user, 'withdrawal', $recharge, '20', [$tag->id]);

    $this->actingAs($user);
    $row = app(RechargeTagService::class)->tagBalances($user)->first();

    expect($row['id'])->toBe($tag->id)
        ->and($row['settled'])->toBeFalse();
});

it('deactivates only settled active tags', function () {
    $user = rechargeUser();
    $recharge = Category::factory()->for($user)->create(['tag_requirement' => 'required_nil']);
    $settled = Tag::factory()->for($user)->create(['active' => true]);
    $open = Tag::factory()->for($user)->create(['active' => true]);
    rechargeItem($user, 'withdrawal', $recharge, '50', [$settled->id]);
    rechargeItem($user, 'deposit', $recharge, '50', [$settled->id]);
    rechargeItem($user, 'withdrawal', $recharge, '50', [$open->id]);

    // Asking for the open tag too must not deactivate it
    $this->actingAs($user)
        ->post(route('reports.recharges.deactivate-settled'), ['tag_ids' => [$settled->id, $open->id]])
        ->assertRedirect(route('reports.recharges.open'));

    expect($settled->fresh()->active)->toBeFalse()
        ->and($open->fresh()->active)->toBeTrue();
});

it('does not deactivate another user\'s settled tags', function () {
    $owner = rechargeUser();
    $recharge = Category::factory()->for($owner)->create(['tag_requirement' => 'required_nil']);
    $tag = Tag::factory()->for($owner)->create(['active' => true]);
    rechargeItem($owner, 'withdrawal', $recharge, '50', [$tag->id]);
    rechargeItem($owner, 'deposit', $recharge, '50', [$tag->id]);

    $intruder = rechargeUser();
    $this->actingAs($intruder)
        ->post(route('reports.recharges.deactivate-settled'), ['tag_ids' => [$tag->id]])
        ->assertRedirect();

    expect($tag->fresh()->active)->toBeTrue();
});

it('returns the recharge summary for the dashboard widget', function () {
    $user = rechargeUser();

    Sanctum::actingAs($user, ['read']);
    $this->getJson(route('api.v1.reports.recharges.summary'))
        ->assertOk()
        ->assertExactJson(['enabled' => false]);

    $recharge = Category::factory()->for($user)->create(['tag_requirement' => 'required_nil']);
    $tag = Tag::factory()->for($user)->create();
    rechargeItem($user, 'withdrawal', $recharge, '10');
    rechargeItem($user, 'withdrawal', $recharge, '10', [$tag->id]);

    $this->getJson(route('api.v1.reports.recharges.summary'))
        ->assertOk()
        ->assertExactJson([
            'enabled' => true,
            'untagged_items' => 1,
            'open_tags' => 1,
            'settled_active_tags' => 0,
        ]);
});

it('exposes the tag requirement in reference data for the transaction form', function () {
    $user = rechargeUser();
    $recharge = Category::factory()->for($user)->create(['tag_requirement' => 'required']);

    $this->actingAs($user)
        ->getJson(route('api.v1.reference-data'))
        ->assertOk()
        ->assertJsonFragment(['id' => $recharge->id, 'tag_requirement' => 'required']);
});

it('shows the recharge report menu links only once a category requires a tag', function (string $requirement, bool $visible) {
    $user = rechargeUser();
    Category::factory()->for($user)->create(['tag_requirement' => $requirement]);
    // Another user's category makes no difference
    Category::factory()->for(rechargeUser())->create(['tag_requirement' => 'required']);

    $response = $this->actingAs($user)->get(route('categories.create'))->assertOk();

    foreach (['reports.recharges.untagged', 'reports.recharges.open'] as $route) {
        $visible
            ? $response->assertSee('href="' . route($route) . '"', false)
            : $response->assertDontSee('href="' . route($route) . '"', false);
    }
})->with([
    'no requirement' => ['none', false],
    'reminder' => ['required', true],
    'claim' => ['required_nil', true],
]);

it('keeps the recharge reports reachable by URL when no category requires a tag', function () {
    $user = rechargeUser();

    $this->actingAs($user)->get(route('reports.recharges.untagged'))->assertOk();
    $this->actingAs($user)->get(route('reports.recharges.open'))->assertOk();
});

it('tells the dashboard whether the recharge widget is available', function () {
    $user = rechargeUser();

    $this->actingAs($user)->get(route('home'))->assertOk()->assertSee('"hasTagRequiredCategories":false', false);

    Category::factory()->for($user)->create(['tag_requirement' => 'required']);

    $this->actingAs($user)->get(route('home'))->assertOk()->assertSee('"hasTagRequiredCategories":true', false);
});

it('leaves the tags of reminder categories out of the open tags', function () {
    $user = rechargeUser();
    $reminder = Category::factory()->for($user)->create(['tag_requirement' => 'required']);
    rechargeItem($user, 'withdrawal', $reminder, '20', [Tag::factory()->for($user)->create()->id]);

    $this->actingAs($user);
    expect(app(RechargeTagService::class)->tagBalances($user))->toBeEmpty();
});

it('derives the recharge tolerance from the decimal precision of the currency', function (string $isoCode, ?int $precision, string $expected) {
    $currency = Currency::factory()->for(User::factory()->create())->create([
        'iso_code' => $isoCode,
        'generic_decimal_precision' => $precision,
    ]);

    expect((string) $currency->rechargeTolerance())->toBe($expected);
})->with([
    'two decimals' => ['EUR', 2, '0.01'],
    'no decimals' => ['EUR', 0, '1'],
    'as precise as stored amounts' => ['EUR', 4, '0.0001'],
    'not set, two decimals are usual' => ['EUR', null, '0.01'],
    'not set, no decimals are usual' => ['JPY', null, '1'],
    'not set, unknown currency' => ['QQQ', null, '0.01'],
]);

it('settles claims within the recharge tolerance of the base currency', function (?string $tolerance, bool $settled) {
    $user = rechargeUser();
    $user->currencies()->sole()->update(['generic_decimal_precision' => 2, 'recharge_tolerance' => $tolerance]);
    // The value of any other currency is not used
    Currency::factory()->for($user)->create(['recharge_tolerance' => '1000']);
    $recharge = Category::factory()->for($user)->create(['tag_requirement' => 'required_nil']);
    $tag = Tag::factory()->for($user)->create();
    rechargeItem($user, 'withdrawal', $recharge, '100', [$tag->id]);
    rechargeItem($user, 'deposit', $recharge, '97.5', [$tag->id]);

    $this->actingAs($user);
    expect(app(RechargeTagService::class)->tagBalances($user)->sole()['settled'])->toBe($settled);

    $this->get(route('reports.recharges.open'))
        ->assertOk()
        ->assertSee('data-decimal="' . ($tolerance ?? '0.01') . '"', false);
})->with([
    'empty' => [null, false],
    'below the difference' => ['2.49', false],
    'equal to the difference' => ['2.5', true],
    'zero, i.e. exact' => ['0', false],
]);

it('saves the recharge tolerance from the currency form', function (string $input, ?string $stored) {
    $user = rechargeUser();
    $currency = $user->currencies()->sole();
    $currency->update(['recharge_tolerance' => '3']);

    $this->actingAs($user)
        ->patch(route('currencies.update', $currency), [
            'name' => $currency->name,
            'iso_code' => $currency->iso_code,
            'recharge_tolerance' => $input,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('currencies.index'));

    expect($currency->fresh()->getRawOriginal('recharge_tolerance'))->toBe($stored);

    $this->get(route('currencies.edit', $currency))->assertOk();
})->with([
    'a value' => ['7.5', '7.5000'],
    'emptied' => ['', null],
]);

it('rejects an invalid recharge tolerance', function (string $input) {
    $user = rechargeUser();
    $currency = $user->currencies()->sole();

    $this->actingAs($user)
        ->patch(route('currencies.update', $currency), [
            'name' => $currency->name,
            'iso_code' => $currency->iso_code,
            'recharge_tolerance' => $input,
        ])
        ->assertSessionHasErrors('recharge_tolerance');
})->with(['-1', '0.00001', '100000000', 'abc']);

it('shows the tag requirement field on the category form', function () {
    $this->actingAs(rechargeUser())
        ->get(route('categories.create'))
        ->assertOk()
        ->assertSee('name="tag_requirement"', false);
});

it('keeps the stored tag requirement of a category when the form does not send it', function () {
    // Clients that do not know the field must not reset the value
    $user = rechargeUser();
    $category = Category::factory()->for($user)->create(['tag_requirement' => 'required_nil', 'default_aggregation' => 'month']);

    $this->actingAs($user)
        ->patch(route('categories.update', $category), [
            'name' => 'Renamed',
            'active' => 1,
            'default_aggregation' => 'month',
        ])
        ->assertRedirect();

    expect($category->fresh()->name)->toBe('Renamed')
        ->and($category->fresh()->tag_requirement)->toBe(CategoryTagRequirement::REQUIRED_NIL);
});

it('saves the recharge tracking start date from the user settings form', function () {
    $user = rechargeUser();

    $this->actingAs($user)
        ->patchJson(route('api.v1.users.me.settings'), [
            'language' => 'hu',
            'locale' => 'hu-HU',
            'start_date' => '2021-01-01',
            'end_date' => '2021-12-31',
            'account_details_date_range' => 'yesterday',
            'auto_merge_standard_transaction_items' => false,
            'recharge_start_date' => '2026-01-01',
        ])
        ->assertOk()
        ->assertJsonPath('data.recharge_start_date', '2026-01-01');

    expect($user->refresh()->recharge_start_date->format('Y-m-d'))->toBe('2026-01-01');
});

it('hides untagged items dated before the recharge tracking start date', function () {
    $user = rechargeUser();
    $user->update(['recharge_start_date' => '2026-03-01']);
    $recharge = Category::factory()->for($user)->create(['tag_requirement' => 'required']);

    rechargeItem($user, 'withdrawal', $recharge, '10', date: '2026-02-28');
    $onDate = rechargeItem($user, 'withdrawal', $recharge, '20', date: '2026-03-01');

    $this->actingAs($user);
    expect(app(RechargeTagService::class)->untaggedItems($user)->pluck('id')->all())->toBe([$onDate->id]);
});

it('hides tags whose latest item is before the recharge tracking start date, keeping the full balance of the others', function () {
    $user = rechargeUser();
    $user->update(['recharge_start_date' => '2026-03-01']);
    $recharge = Category::factory()->for($user)->create(['tag_requirement' => 'required_nil']);
    $old = Tag::factory()->for($user)->create();
    $spanning = Tag::factory()->for($user)->create();

    rechargeItem($user, 'withdrawal', $recharge, '30', [$old->id], date: '2026-01-15');
    // Spent before the start date, reimbursed after it: settled, not an open balance
    rechargeItem($user, 'withdrawal', $recharge, '50', [$spanning->id], date: '2026-02-10');
    rechargeItem($user, 'deposit', $recharge, '50', [$spanning->id], date: '2026-03-05');

    $this->actingAs($user);
    $balances = app(RechargeTagService::class)->tagBalances($user);

    expect($balances->pluck('id')->all())->toBe([$spanning->id])
        ->and($balances->first()['settled'])->toBeTrue();
});

it('keeps a tag whose only activity after the recharge tracking start date is a transfer, without counting the transfer', function () {
    $user = rechargeUser();
    AccountEntity::factory()->asAccount($user)->create();
    $user->update(['recharge_start_date' => '2026-03-01']);
    $recharge = Category::factory()->for($user)->create(['tag_requirement' => 'required_nil']);
    $tag = Tag::factory()->for($user)->create();

    rechargeItem($user, 'withdrawal', $recharge, '40', [$tag->id], date: '2026-02-10');
    rechargeItem($user, 'transfer', $recharge, '40', [$tag->id], date: '2026-03-05');

    $this->actingAs($user);
    $balances = app(RechargeTagService::class)->tagBalances($user);

    expect($balances->pluck('id')->all())->toBe([$tag->id])
        ->and($balances->first()['balance'])->toBe('-40.0000')
        ->and($balances->first()['settled'])->toBeFalse();
});

it('never settles a tag whose balance has an unconverted foreign amount', function () {
    $user = rechargeUser();
    // A second currency with no rates to the base currency
    $foreign = Currency::factory()->for($user)->create();
    $recharge = Category::factory()->for($user)->create(['tag_requirement' => 'required_nil']);
    $tag = Tag::factory()->for($user)->create(['active' => true]);

    // 50 in the base currency out, 50 in the foreign currency back: nets to zero only unconverted
    rechargeItem($user, 'withdrawal', $recharge, '50', [$tag->id]);
    rechargeItem($user, 'deposit', $recharge, '50', [$tag->id], currencyId: $foreign->id);

    $this->actingAs($user);
    $service = app(RechargeTagService::class);
    $row = $service->tagBalances($user)->first();

    expect($row['rates_missing'])->toBeTrue()
        ->and($row['settled'])->toBeFalse()
        ->and($service->deactivateSettled($user))->toBe(0)
        ->and($service->summary($user)['settled_active_tags'])->toBe(0)
        ->and($tag->fresh()->active)->toBeTrue();
});
