<?php

use App\Models\AccountEntity;
use App\Models\Category;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\Investment;
use App\Models\InvestmentGroup;
use App\Models\Tag;
use App\Models\Transaction;
use App\Models\TransactionDetailInvestment;
use App\Models\TransactionDetailStandard;
use App\Models\User;
use App\Services\TransactionSearchService;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;

/*
 * Pins the filters, user scoping, only_count and base-currency amounts of GET /api/v1/transactions.
 *
 * Fixture (USD is the base currency; the EUR account's rate is 2):
 *   groceries  2026-01-10  withdrawal  checking -> shop      child category, tagged
 *   salary     2026-02-10  deposit     employer -> checking  income category
 *   transfer   2026-03-10  transfer    checking -> euro
 *   euroMeal   2026-03-20  withdrawal  euro -> shop          parent category
 *   buy        2026-02-20  buy         checking, stock
 *   buyOther   2026-04-10  buy         euro, bond
 */

function findTransactionsWorld(User $user): array
{
    $usd = Currency::factory()->for($user)->fromIsoCodes(['USD'])->create(['base' => true]);
    $eur = Currency::factory()->for($user)->fromIsoCodes(['EUR'])->create();
    CurrencyRate::factory()->betweenCurrencies($eur, $usd)->create(['date' => '2026-01-01', 'rate' => 2]);

    $account = fn (string $name, Currency $currency) => AccountEntity::factory()
        ->asAccount($user, ['currency_id' => $currency->id])->create(['name' => $name]);
    $payee = fn (string $name) => AccountEntity::factory()->asPayee($user)->create(['name' => $name]);

    $checking = $account('Checking', $usd);
    $euro = $account('Euro account', $eur);
    $shop = $payee('Shop');
    $employer = $payee('Employer');

    $parent = Category::factory()->for($user)->create(['parent_id' => null]);
    $child = Category::factory()->for($user)->create(['parent_id' => $parent->id]);
    $income = Category::factory()->for($user)->create(['parent_id' => null]);
    $tag = Tag::factory()->for($user)->create();

    $group = InvestmentGroup::factory()->for($user)->create();
    $investment = fn (Currency $currency) => Investment::factory()->create([
        'user_id' => $user->id,
        'investment_group_id' => $group->id,
        'currency_id' => $currency->id,
    ]);
    $stock = $investment($usd);
    $bond = $investment($eur);

    // Built without the factory's random items, so that every amount and category is known
    $standard = function (string $type, string $date, $from, $to, $currency, $amount, ?Category $category = null, $amountTo = null) use ($user) {
        $transaction = Transaction::forceCreate([
            'user_id' => $user->id,
            'date' => $date,
            'transaction_type' => $type,
            'reconciled' => false,
            'schedule' => false,
            'currency_id' => $currency->id,
            'config_type' => 'standard',
            'config_id' => TransactionDetailStandard::create([
                'account_from_id' => $from->id,
                'account_to_id' => $to->id,
                'amount_from' => $amount,
                'amount_to' => $amountTo ?? $amount,
            ])->id,
        ]);
        if ($category) {
            $transaction->transactionItems()->create(['category_id' => $category->id, 'amount' => $amount]);
        }

        return $transaction;
    };
    $buy = fn (string $date, $account, $investment, $currency) => Transaction::forceCreate([
        'user_id' => $user->id,
        'date' => $date,
        'transaction_type' => 'buy',
        'reconciled' => false,
        'schedule' => false,
        'currency_id' => $currency->id,
        'config_type' => 'investment',
        'config_id' => TransactionDetailInvestment::create([
            'account_id' => $account->id,
            'investment_id' => $investment->id,
            'price' => 10,
            'quantity' => 1,
        ])->id,
    ]);

    $groceries = $standard('withdrawal', '2026-01-10', $checking, $shop, $usd, 30, $child);
    $groceries->transactionItems()->first()->tags()->attach($tag);

    return [
        'ids' => [
            'checking' => $checking->id, 'euro' => $euro->id,
            'shop' => $shop->id, 'employer' => $employer->id,
            'parent' => $parent->id, 'child' => $child->id, 'income' => $income->id,
            'tag' => $tag->id, 'stock' => $stock->id, 'bond' => $bond->id,
        ],
        'transactions' => [
            'groceries' => $groceries->id,
            'salary' => $standard('deposit', '2026-02-10', $employer, $checking, $usd, 1000, $income)->id,
            'transfer' => $standard('transfer', '2026-03-10', $checking, $euro, $usd, 100, null, 50)->id,
            'euroMeal' => $standard('withdrawal', '2026-03-20', $euro, $shop, $eur, 12.5, $parent)->id,
            'buy' => $buy('2026-02-20', $checking, $stock, $usd)->id,
            'buyOther' => $buy('2026-04-10', $euro, $bond, $eur)->id,
        ],
    ];
}

/** Replaces fixture names in the filters (e.g. 'shop') with their ids; other values stay as they are. */
function findTransactionsUrl(array $filters, array $ids): string
{
    array_walk_recursive($filters, function (&$value) use ($ids) {
        $value = $ids[$value] ?? $value;
    });

    return route('api.v1.transactions.index', $filters);
}

beforeEach(function () {
    // Another user with the same data set: none of it may ever show up
    $this->foreign = findTransactionsWorld(User::factory()->create());

    $this->user = User::factory()->create();
    $this->world = findTransactionsWorld($this->user);
    Sanctum::actingAs($this->user, ['read']);
});

it('returns and counts the transactions matching the filters', function (array $filters, array $expected) {
    $expectedIds = array_map(fn ($name) => $this->world['transactions'][$name], $expected);

    $response = $this->getJson(findTransactionsUrl($filters, $this->world['ids']))
        ->assertOk()
        ->assertJsonMissingPath('count');
    expect($response->json('data.*.id'))->toEqualCanonicalizing($expectedIds);

    $this->getJson(findTransactionsUrl($filters + ['only_count' => 1], $this->world['ids']))
        ->assertOk()
        ->assertExactJson(['data' => [], 'count' => count($expected)]);
})->with([
    'date_from is inclusive' => [['date_from' => '2026-03-10'], ['transfer', 'euroMeal', 'buyOther']],
    'date_to is inclusive' => [['date_to' => '2026-02-10'], ['groceries', 'salary']],
    'date range' => [['date_from' => '2026-02-01', 'date_to' => '2026-02-28'], ['salary', 'buy']],
    'account, on either side and for investments' => [['accounts' => ['checking']], ['groceries', 'salary', 'transfer', 'buy']],
    'multiple accounts' => [['accounts' => ['checking', 'euro']], ['groceries', 'salary', 'transfer', 'euroMeal', 'buy', 'buyOther']],
    'payee as recipient' => [['payees' => ['shop']], ['groceries', 'euroMeal']],
    'payee as source' => [['payees' => ['employer']], ['salary']],
    'child category' => [['categories' => ['child']], ['groceries']],
    'parent category includes its children' => [['categories' => ['parent']], ['groceries', 'euroMeal']],
    'tag' => [['tags' => ['tag']], ['groceries']],
    'standard type' => [['types' => ['withdrawal']], ['groceries', 'euroMeal']],
    'standard and investment types' => [['types' => ['deposit', 'buy']], ['salary', 'buy', 'buyOther']],
    'investment excludes standard transactions' => [['investments' => ['stock']], ['buy']],
    'account and payee must both match' => [['accounts' => ['euro'], 'payees' => ['shop']], ['euroMeal']],
    'account and investment must both match' => [['accounts' => ['checking'], 'investments' => ['bond']], []],
    'category excludes investment transactions' => [['date_from' => '2026-01-01', 'categories' => ['income']], ['salary']],
    'unknown category matches nothing' => [['categories' => [999999999]], []],
]);

it('returns nothing without any filter', function () {
    $this->getJson(route('api.v1.transactions.index'))
        ->assertOk()->assertExactJson(['data' => [], 'count' => 0]);
    $this->getJson(route('api.v1.transactions.index', ['only_count' => 1]))
        ->assertOk()->assertExactJson(['data' => [], 'count' => 0]);
});

it('ignores a false only_count', function () {
    $this->getJson(findTransactionsUrl(['tags' => ['tag'], 'only_count' => 0], $this->world['ids']))
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('count');
});

it('never matches through another user\'s ids', function (array $filters) {
    $this->getJson(findTransactionsUrl($filters, $this->foreign['ids']))
        ->assertOk()->assertExactJson(['data' => []]);
    $this->getJson(findTransactionsUrl($filters + ['only_count' => 1], $this->foreign['ids']))
        ->assertOk()->assertExactJson(['data' => [], 'count' => 0]);
})->with([
    'account' => [['accounts' => ['checking']]],
    'payee' => [['payees' => ['shop']]],
    'category' => [['categories' => ['parent']]],
    'tag' => [['tags' => ['tag']]],
    'investment' => [['investments' => ['stock']]],
]);

it('excludes scheduled transactions', function () {
    Transaction::whereKey($this->world['transactions']['groceries'])->update(['schedule' => true]);
    Transaction::whereKey($this->world['transactions']['buy'])->update(['schedule' => true]);

    $this->getJson(findTransactionsUrl(['accounts' => ['checking'], 'only_count' => 1], $this->world['ids']))
        ->assertExactJson(['data' => [], 'count' => 2]);
});

it('adds the base-currency rate and amounts', function () {
    $data = $this->getJson(findTransactionsUrl(['date_from' => '2026-01-01'], $this->world['ids']))
        ->assertOk()->collect('data')->keyBy('id');

    $euroMeal = $data[$this->world['transactions']['euroMeal']];
    expect($euroMeal['currencyRateToBase'])->toEqual(2)
        ->and($euroMeal['config']['amount_from_base'])->toBeString()->toEqual('25.0000')
        ->and($euroMeal['config']['amount_to_base'])->toBeString()->toEqual('25.0000')
        ->and($euroMeal['transaction_items'][0]['amount_in_base'])->toBeString()->toEqual('25.0000');

    // Base currency: rate 1, amounts unchanged
    $groceries = $data[$this->world['transactions']['groceries']];
    expect($groceries['currencyRateToBase'])->toEqual(1)
        ->and($groceries['transaction_items'][0]['amount_in_base'])->toEqual('30.0000');

    $buyOther = $data[$this->world['transactions']['buyOther']];
    expect($buyOther['currencyRateToBase'])->toEqual(2)
        ->and($buyOther['config'])->not->toHaveKey('amount_from_base');
});

it('uses the same rates for all chunks of a search', function () {
    // Standard and investment transactions are loaded in separate chunks
    $found = app(TransactionSearchService::class)->find($this->user, ['accounts' => [$this->world['ids']['euro']]]);
    expect($found->current()->config_type)->toBe('standard');

    CurrencyRate::where('from_id', $this->user->currencies()->where('iso_code', 'EUR')->value('id'))->update(['rate' => 3]);
    Cache::flush();

    $rates = [];
    for (; $found->valid(); $found->next()) {
        $rates[$found->current()->id] = $found->current()->currencyRateToBase;
    }
    expect($rates[$this->world['transactions']['euroMeal']])->toEqual(2)
        ->and($rates[$this->world['transactions']['buyOther']])->toEqual(2);
});

it('includes the relations the frontend reads', function () {
    $data = $this->getJson(findTransactionsUrl(['accounts' => ['checking']], $this->world['ids']))
        ->collect('data')->keyBy('id');

    expect($data[$this->world['transactions']['groceries']])
        ->toHaveKeys(['currency', 'config.account_from.config.currency', 'config.account_to', 'transaction_items.0.tags.0', 'transaction_items.0.category.parent'])
        ->and($data[$this->world['transactions']['buy']])
        ->toHaveKeys(['currency', 'config.account.config.currency', 'config.investment', 'transaction_schedule']);
});

it('returns an error instead of a partial list above the limit', function () {
    // 4 transactions match
    $url = fn (array $extra = []) => findTransactionsUrl(['accounts' => ['checking']] + $extra, $this->world['ids']);

    config(['yaffa.transaction_search_limit' => 4]);
    $this->getJson($url())->assertOk()->assertJsonCount(4, 'data');

    config(['yaffa.transaction_search_limit' => 3]);
    foreach ([$url(), $url(['unlimited' => 0])] as $limited) {
        $this->getJson($limited)
            ->assertUnprocessable()
            ->assertJsonMissingPath('data')
            ->assertJsonPath('error.code', 'TOO_MANY_TRANSACTIONS')
            ->assertJsonPath('error.count', 4)
            ->assertJsonPath('error.limit', 3);
    }

    $this->getJson($url(['unlimited' => 1]))->assertOk()->assertJsonCount(4, 'data');
    $this->getJson($url(['only_count' => 1]))->assertOk()->assertExactJson(['data' => [], 'count' => 4]);
});

it('does not count other users\' transactions towards the limit', function () {
    config(['yaffa.transaction_search_limit' => 6]);

    $this->getJson(findTransactionsUrl(['date_from' => '2026-01-01'], $this->world['ids']))
        ->assertOk()->assertJsonCount(6, 'data');
});

it('rejects an invalid unlimited flag', function () {
    $this->getJson(findTransactionsUrl(['tags' => ['tag'], 'unlimited' => 'maybe'], $this->world['ids']))
        ->assertJsonValidationErrors('unlimited');
});

it('ignores empty dates', function () {
    // Next to another filter or date
    $this->getJson(findTransactionsUrl(['tags' => ['tag'], 'date_from' => '', 'date_to' => ''], $this->world['ids']))
        ->assertOk()->assertJsonCount(1, 'data');
    $this->getJson(findTransactionsUrl(['date_from' => '', 'date_to' => '2026-02-10'], $this->world['ids']))
        ->assertOk()->assertJsonCount(2, 'data');

    // On their own they are no search criteria, also in a JSON body
    $this->getJson(route('api.v1.transactions.index', ['date_from' => '', 'date_to' => '']))
        ->assertOk()->assertExactJson(['data' => [], 'count' => 0]);
    $this->json('GET', route('api.v1.transactions.index'), ['date_from' => null])
        ->assertOk()->assertExactJson(['data' => [], 'count' => 0]);
});
