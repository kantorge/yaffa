<?php

use App\Enums\TransactionType as TransactionTypeEnum;
use App\Models\AccountEntity;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionDetailStandard;
use App\Models\User;

/*
 * Converted from the Dusk test of the same name (tests/Browser/Pages/Transactions), one it() per method.
 * Random dropdown picks became fixed demo-seed accounts, payees and categories, so failures are reproducible.
 */

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($this->user);
});

// Tests call `$page = visit(...)` themselves: the browser plugin only treats a test as a browser test if its own
// closure does (see tests/CLAUDE.md)
function standardStandaloneReady(object $page): object
{
    // The account and payee selects are locked until their data is loaded, and a click on a locked one is lost
    test()->waitUntil($page, "document.querySelector('#transactionFormStandard')?.dataset.loaded === 'true'");

    return $page;
}

function standardStandaloneFillWithdrawal(object $page): object
{
    test()->chooseTomSelectOption($page, 'account_from', 'Cash account EUR', 'Cash account EUR');
    test()->chooseTomSelectOption($page, 'account_to', 'Auchan', 'Auchan');
    $page->type('#transaction_amount_from', '100');

    $categorySelectId = test()->addTransactionItem($page);
    test()->chooseTomSelectOption($page, $categorySelectId, 'Groceries', Category::firstWhere('name', 'Groceries')->full_name);

    return $page->type('#transaction_item_container .transaction_item_row input.transaction_item_amount', '100');
}

function standardStandaloneSave(object $page, string $callback): void
{
    $page->select('[dusk="action-after-save"]', $callback)
        ->click('#transactionFormStandard-Save');
}

function standardStandaloneSwitchType(object $page, string $type): void
{
    // A type change recreates the account/payee select of every side whose kind changes (account <-> payee).
    // Wait for the new instances, or a following search could hit the old, soon-destroyed one.
    $oldType = $page->script("() => document.querySelector('[dusk^=\"transaction-type-\"].active').getAttribute('dusk').replace('transaction-type-', '')");
    $kinds = ['withdrawal' => ['account', 'payee'], 'deposit' => ['payee', 'account'], 'transfer' => ['account', 'account']];
    $page->script('() => { window.__oldSelects = { from: account_from.tomselect, to: account_to.tomselect }; }');

    // The form only asks for confirmation when the change discards something: a selected account/payee on a side
    // whose kind changes, or any item when moving to transfer
    $losesData = $type === 'transfer' && $page->script("() => document.querySelectorAll('#transaction_item_container .transaction_item_row').length") > 0;
    foreach (['from', 'to'] as $i => $side) {
        $losesData = $losesData || ($kinds[$oldType][$i] !== $kinds[$type][$i]
            && $page->script("() => !!account_{$side}.tomselect.getValue()"));
    }

    $page->click("[dusk=\"transaction-type-{$type}\"]");
    if ($losesData) {
        test()->confirmSwal($page);
        // SweetAlert hands focus back to the clicked button shortly after closing; a dropdown opened before that
        // would lose focus and close again
        test()->waitUntil($page, "document.activeElement === document.querySelector('[dusk=\"transaction-type-{$type}\"]')");
    } else {
        $page->assertNotPresent('.swal2-popup');
    }

    foreach (['from', 'to'] as $i => $side) {
        if ($kinds[$oldType][$i] !== $kinds[$type][$i]) {
            test()->waitUntil($page, "document.querySelector('#account_{$side}').tomselect && document.querySelector('#account_{$side}').tomselect !== window.__oldSelects.{$side}");
        }
    }
    test()->waitUntil($page, "document.querySelector('[dusk=\"transaction-type-{$type}\"]').classList.contains('active')");
}

const STANDARD_FORM_SAVED = "document.querySelector('.toast-container')?.textContent.includes('Transaction added')";

it('loads the standard transaction form', function () {
    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneReady($page);
    $actions = '[dusk="action-after-save"]';

    $page->assertVisible($actions)
        ->assertVisible('#transactionFormStandard-Save')
        ->assertPresent("{$actions} option[value=\"returnToPrimaryAccount\"]")
        ->assertNotPresent("{$actions} option[value=\"returnToSecondaryAccount\"]");

    standardStandaloneSwitchType($page, 'transfer');

    $page->assertPresent("{$actions} option[value=\"returnToPrimaryAccount\"]")
        ->assertPresent("{$actions} option[value=\"returnToSecondaryAccount\"]");
})->group('critical');

it('does not submit the standard transaction form with errors', function () {
    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneReady($page);

    $page->click('#transactionFormStandard-Save');
    $this->waitUntil($page, "document.querySelector('#transactionFormStandard .alert.alert-danger')");

    $page->assertRoute('transaction.create', ['type' => 'standard']);
})->group('critical');

it('displays the currency correctly for various settings', function () {
    $amountFromCurrency = '[dusk="label-amountFrom-currency"]';
    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneReady($page);

    $page->assertNotPresent($amountFromCurrency);

    // Withdrawal: the currency follows account from
    $this->chooseTomSelectOption($page, 'account_from', 'Investment account EUR', 'Investment account EUR');
    $page->assertSeeIn('#account_from + .ts-wrapper .ts-control', 'Investment account EUR');
    $this->waitForTextIn($page, $amountFromCurrency, '€');

    $this->clearTomSelect($page, 'account_from');
    $this->waitUntil($page, "!document.querySelector('{$amountFromCurrency}')");

    // Deposit: the type change resets both sides, then the currency follows account to
    $this->chooseTomSelectOption($page, 'account_from', 'Investment account EUR', 'Investment account EUR');
    standardStandaloneSwitchType($page, 'deposit');
    $page->assertNotPresent($amountFromCurrency);

    $this->chooseTomSelectOption($page, 'account_to', 'Investment account EUR', 'Investment account EUR');
    $this->waitForTextIn($page, $amountFromCurrency, '€');

    $this->clearTomSelect($page, 'account_to');
    $this->waitUntil($page, "!document.querySelector('{$amountFromCurrency}')");

    // Transfer: account to stays selected (it is an account on both types), but its currency is reset
    $this->chooseTomSelectOption($page, 'account_to', 'Investment account EUR', 'Investment account EUR');
    standardStandaloneSwitchType($page, 'transfer');
    $page->assertSeeIn('#account_to + .ts-wrapper .ts-control', 'Investment account EUR')
        ->assertNotPresent($amountFromCurrency);

    $this->chooseTomSelectOption($page, 'account_from', 'Cash account EUR', 'Cash account EUR');
    $this->waitForTextIn($page, $amountFromCurrency, '€');

    // A different currency on account from shows both amounts with their own currencies
    $this->chooseTomSelectOption($page, 'account_from', 'Cash account USD', 'Cash account USD');
    $this->waitForTextIn($page, $amountFromCurrency, '$');
    $this->waitForTextIn($page, '[dusk="label-amountTo-currency"]', '€');
})->group('critical');

it('submits a deposit transaction form', function () {
    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneReady($page);
    standardStandaloneSwitchType($page, 'deposit');

    $this->chooseTomSelectOption($page, 'account_to', 'Cash account EUR', 'Cash account EUR');
    $this->chooseTomSelectOption($page, 'account_from', 'Auchan', 'Auchan');
    $page->type('#transaction_amount_from', '100');

    $categorySelectId = $this->addTransactionItem($page);
    $this->chooseTomSelectOption($page, $categorySelectId, 'Groceries', Category::firstWhere('name', 'Groceries')->full_name);
    $page->type('#transaction_item_container .transaction_item_row input.transaction_item_amount', '100')
        ->click('#transactionFormStandard-Save');

    $this->waitUntil($page, STANDARD_FORM_SAVED);
})->group('critical');

it('submits a transfer transaction form with the same currencies', function () {
    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneReady($page);
    standardStandaloneSwitchType($page, 'transfer');

    $this->chooseTomSelectOption($page, 'account_from', 'Cash account USD', 'Cash account USD');
    $this->chooseTomSelectOption($page, 'account_to', 'Investment account USD', 'Investment account USD');
    $page->type('#transaction_amount_from', '100')
        ->assertMissing('#transaction_amount_to')
        ->click('#transactionFormStandard-Save');

    $this->waitUntil($page, STANDARD_FORM_SAVED);
})->group('critical');

it('submits a transaction form with different currencies', function () {
    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneReady($page);
    standardStandaloneSwitchType($page, 'transfer');

    $this->chooseTomSelectOption($page, 'account_from', 'Cash account USD', 'Cash account USD');
    $this->chooseTomSelectOption($page, 'account_to', 'Investment account EUR', 'Investment account EUR');
    $page->type('#transaction_amount_from', '100');
    $this->waitUntil($page, "document.querySelector('#transaction_amount_to')");

    // Amount to is required when the currencies differ
    $page->click('#transactionFormStandard-Save');
    $this->waitForTextIn($page, '#transactionFormStandard .alert', 'The amount to field is required.');

    // The exchange rate is shown once amount to is set
    $page->type('#transaction_amount_to', '100')
        ->click('#transactionFormStandard');
    $this->waitForTextIn($page, '[dusk="label-transaction-exchange-rate"]', '1.0000');

    $page->click('#transactionFormStandard-Save');
    $this->waitUntil($page, STANDARD_FORM_SAVED);
})->group('critical');

it('opens a new form after saving with the "add an other transaction" callback', function () {
    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneFillWithdrawal(standardStandaloneReady($page));
    standardStandaloneSave($page, 'create');

    $this->waitUntil($page, STANDARD_FORM_SAVED);
    $page->assertRoute('transaction.create', ['type' => 'standard']);
})->group('critical');

it('opens the clone form after saving with the "clone this transaction" callback', function () {
    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneFillWithdrawal(standardStandaloneReady($page));
    standardStandaloneSave($page, 'clone');

    $this->waitUntil($page, "location.pathname.includes('/clone')");
    $page->assertRoute('transaction.open', [
        'action' => 'clone',
        'transaction' => Transaction::orderByDesc('id')->first()->id,
    ]);
})->group('critical');

it('shows the transaction after saving with the "show transaction" callback', function () {
    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneFillWithdrawal(standardStandaloneReady($page));
    standardStandaloneSave($page, 'show');

    $this->waitUntil($page, "location.pathname.includes('/show')");
    $page->assertRoute('transaction.open', [
        'action' => 'show',
        'transaction' => Transaction::orderByDesc('id')->first()->id,
    ]);
})->group('critical');

it('returns to the selected account after saving with the "return to selected account" callback', function () {
    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneFillWithdrawal(standardStandaloneReady($page));
    standardStandaloneSave($page, 'returnToPrimaryAccount');

    $account = AccountEntity::firstWhere('name', 'Cash account EUR');
    $this->waitUntil($page, "location.pathname === '" . route('account-entity.show', ['account_entity' => $account->id], false) . "'");
    expect(Transaction::orderByDesc('id')->with('config')->first()->config->account_from_id)->toBe($account->id);
})->group('critical');

it('returns to the target account of a transfer after saving with the "return to target account" callback', function () {
    $account = AccountEntity::firstWhere('name', 'Cash account USD');

    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneReady($page);
    standardStandaloneSwitchType($page, 'transfer');

    $this->chooseTomSelectOption($page, 'account_to', $account->name, $account->name);
    $this->chooseTomSelectOption($page, 'account_from', 'Investment account EUR', 'Investment account EUR');
    $this->waitUntil($page, "document.querySelector('#transaction_amount_to')");
    $page->type('#transaction_amount_from', '100')
        ->type('#transaction_amount_to', '100');
    standardStandaloneSave($page, 'returnToSecondaryAccount');

    $path = route('account-entity.show', ['account_entity' => $account->id], false);
    $this->waitUntil($page, "location.pathname === '{$path}'");
})->group('critical');

it('returns to the dashboard after saving with the "return to dashboard" callback', function () {
    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneFillWithdrawal(standardStandaloneReady($page));
    standardStandaloneSave($page, 'returnToDashboard');

    $this->waitUntil($page, "location.pathname === '" . route('home', [], false) . "'");
})->group('critical');

it('returns to the previous page after saving with the "return to previous page" callback', function () {
    $page = visit(route('tags.index'));
    $page->navigate(route('transaction.create', ['type' => 'standard']));

    standardStandaloneFillWithdrawal(standardStandaloneReady($page));
    standardStandaloneSave($page, 'back');

    $this->waitUntil($page, "location.pathname === '" . route('tags.index', [], false) . "'");
})->group('critical');

it('returns to the page the form was opened from by default', function () {
    $account = AccountEntity::firstWhere('name', 'Cash account EUR');
    $path = route('account.history', ['account' => $account->id], false);
    $page = visit(url($path));
    $this->waitUntil($page, "document.querySelector('a[href*=\"account_from={$account->id}\"]')");
    $page->script("() => document.querySelector('a[href*=\"account_from={$account->id}\"]').click()");
    $this->waitUntil($page, "location.pathname.includes('/transactions/create')");
    standardStandaloneReady($page);
    $page->assertValue('[dusk="action-after-save"]', 'back');

    standardStandaloneFillWithdrawal($page);
    $page->click('#transactionFormStandard-Save');

    $this->waitUntil($page, "location.pathname === '{$path}'");
})->group('critical');

it('adds a new payee through the modal and uses it', function () {
    $category = Category::factory()->create([
        'user_id' => $this->user->id,
        'parent_id' => Category::where('user_id', $this->user->id)->parentCategory()->inRandomOrder()->first()->id,
        'active' => true,
    ]);

    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneReady($page);
    $this->chooseTomSelectOption($page, 'account_from', 'Cash account EUR', 'Cash account EUR');

    $page->click('#account_to_container > button');
    $this->waitUntil($page, "document.querySelector('#newPayeeModal').classList.contains('show')");
    $page->type('#newPayeeModal-name', 'New Payee From Modal');
    $this->chooseTomSelectOption($page, 'newPayeeModal-category_id', $category->name, $category->full_name);
    $page->click('#newPayeeModal button[type="submit"]');
    $this->waitUntil($page, "!document.querySelector('#newPayeeModal').classList.contains('show')");

    // The new payee is preset on the payee side
    $payee = $this->user->payees()->firstWhere('name', 'New Payee From Modal');
    $this->assertTomSelectValues($page, 'account_to', [$payee->id]);

    $page->type('#transaction_amount_from', '100');
    $categorySelectId = $this->addTransactionItem($page);
    $this->chooseTomSelectOption($page, $categorySelectId, $category->name, $category->full_name);
    $page->type('#transaction_item_container .transaction_item_row input.transaction_item_amount', '100');
    standardStandaloneSave($page, 'show');

    $this->waitUntil($page, "location.pathname.includes('/show')");
    $transaction = Transaction::orderByDesc('id')->with('config.accountTo')->first();
    expect($transaction->config->account_to_id)->toBe($payee->id);
    $this->waitForTextIn($page, '[dusk="label-account-to-name"]', $transaction->config->accountTo->name);
})->group('critical');

it('reactivates a payee through the new payee modal', function () {
    $payee = AccountEntity::factory()->asPayee($this->user)->create(['active' => false]);
    $similarPayee = "#newPayeeModal #similar-payee-list li[data-id=\"{$payee->id}\"]";

    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneReady($page);
    // Real key presses: the similar payee search runs on keyup
    $page->click('#account_to_container > button')
        ->typeSlowly('#newPayeeModal-name', $payee->name, 0);

    $this->waitForTextIn($page, $similarPayee, $payee->name);
    $page->assertSeeIn($similarPayee, '(inactive)')
        ->click("{$similarPayee} a");

    $this->waitUntil($page, "!document.querySelector('#newPayeeModal').classList.contains('show')");
    $this->assertTomSelectValues($page, 'account_to', [$payee->id]);
    $page->assertSeeIn('#account_to + .ts-wrapper .ts-control', $payee->name);

    expect($payee->fresh()->active)->toBeTrue();
})->group('critical');

it('shows the add new payee button next to the payee side of the transaction type', function () {
    $button = fn (string $side) => "#account_{$side}_container > button[data-coreui-target=\"#newPayeeModal\"]";

    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneReady($page);
    $page->assertVisible($button('to'));

    standardStandaloneSwitchType($page, 'deposit');
    $page->assertVisible($button('from'));

    standardStandaloneSwitchType($page, 'transfer');
    $page->assertMissing($button('to'))
        ->assertMissing($button('from'));
})->group('critical');

it('does not allow transaction items for the transfer transaction type', function () {
    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneReady($page);
    $page->type('#transaction_amount_from', '100');
    $this->addTransactionItem($page);

    standardStandaloneSwitchType($page, 'transfer');
    $page->assertNotPresent('[dusk="button-add-transaction-item"]')
        ->assertNotPresent('#transaction_item_container .transaction_item_row');

    standardStandaloneSwitchType($page, 'withdrawal');
    $page->assertEnabled('[dusk="button-add-transaction-item"]')
        ->assertMissing('#transaction_item_container .transaction_item_row');
})->group('critical');

it('loads the edit form of a transfer with different currencies correctly', function () {
    $transaction = Transaction::factory()
        ->for($this->user)
        ->for(
            TransactionDetailStandard::factory()->create([
                'amount_from' => 10,
                'amount_to' => 20,
                'account_from_id' => AccountEntity::firstWhere('name', 'Cash account USD')->id,
                'account_to_id' => AccountEntity::firstWhere('name', 'Cash account EUR')->id,
            ]),
            'config'
        )
        ->create([
            'transaction_type' => TransactionTypeEnum::TRANSFER->value,
            'config_type' => 'standard',
        ]);

    $page = visit(route('transaction.open', ['action' => 'edit', 'transaction' => $transaction->id]));
    $this->assertTomSelectValues($page, 'account_from', [$transaction->config->account_from_id]);
    $this->assertTomSelectValues($page, 'account_to', [$transaction->config->account_to_id]);
    $this->waitUntil($page, "document.querySelector('#transaction_amount_to')");

    $page->assertValue('#transaction_amount_from', '10')
        ->assertValue('#transaction_amount_to', '20');
    $this->waitForTextIn($page, '[dusk="label-transaction-exchange-rate"]', '2.0000');
})->group('critical');

it('changes the date on the standard form', function () {
    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneFillWithdrawal(standardStandaloneReady($page));

    $previousMonthStart = now()->subMonthNoOverflow()->startOfMonth()->format('Y-m-d');
    $page->script("() => {
        const el = document.querySelector('#standard-date');
        el.value = '{$previousMonthStart}';
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }");
    standardStandaloneSave($page, 'show');

    $this->waitUntil($page, "location.pathname.includes('/show')");
    expect(Transaction::orderByDesc('id')->first()->date->format('Y-m-d'))->toBe($previousMonthStart);
})->group('critical');

it('loads all details of the source transaction into the clone form', function () {
    // make() + save() instead of create(), to skip the afterCreating callback that adds random items
    Transaction::factory()
        ->for($this->user)
        ->for(
            TransactionDetailStandard::factory()->create([
                'amount_from' => 100,
                'amount_to' => 100,
                'account_from_id' => $this->user->accounts->first()->id,
                'account_to_id' => $this->user->payees->first()->id,
            ]),
            'config'
        )
        ->make([
            'transaction_type' => TransactionTypeEnum::WITHDRAWAL->value,
            'config_type' => 'standard',
        ])
        ->save();

    $transaction = Transaction::orderByDesc('id')->first();
    $transaction->transactionItems()->create([
        'category_id' => $this->user->categories->first()->id,
        'amount' => 50,
        'comment' => 'Test comment',
    ]);
    $transaction->transactionItems()
        ->create([
            'category_id' => $this->user->categories->last()->id,
            'amount' => 50,
            'comment' => null,
        ])
        ->tags()
        ->attach($this->user->tags->first()->id);
    $items = $transaction->transactionItems()->with('tags')->orderBy('id')->get();

    $page = visit(route('transaction.open', ['action' => 'clone', 'transaction' => $transaction->id]));

    // The Dusk test had these account assertions commented out (the old select widget made them unreliable)
    $this->assertTomSelectValues($page, 'account_from', [$transaction->config->account_from_id]);
    $this->assertTomSelectValues($page, 'account_to', [$transaction->config->account_to_id]);

    // The items keep their creation order
    $this->assertTomSelectValues($page, $this->tomSelectIdByTestId($page, 'transaction-item-category-0'), [$items[0]->category_id]);
    $this->assertTomSelectValues($page, $this->tomSelectIdByTestId($page, 'transaction-item-tags-0'), []);
    $this->assertTomSelectValues($page, $this->tomSelectIdByTestId($page, 'transaction-item-category-1'), [$items[1]->category_id]);
    $this->assertTomSelectValues($page, $this->tomSelectIdByTestId($page, 'transaction-item-tags-1'), [$items[1]->tags->first()->id]);

    $page->assertValue('#transaction_amount_from', '100')
        ->assertValue('#transaction_amount_to', '100')
        ->assertValue('#transaction_item_0 input.transaction_item_amount', '50')
        ->assertValue('#transaction_item_0 input.transaction_item_comment', 'Test comment')
        ->assertValue('#transaction_item_1 input.transaction_item_amount', '50')
        ->assertValue('#transaction_item_1 input.transaction_item_comment', '');
})->group('critical');

it('resets the next date of the original transaction by default when replacing a scheduled item', function () {
    // The transaction factory also creates the schedule
    $transaction = Transaction::factory()
        ->for($this->user)
        ->for(TransactionDetailStandard::factory()->withdrawal($this->user)->create(), 'config')
        ->create([
            'transaction_type' => TransactionTypeEnum::WITHDRAWAL->value,
            'config_type' => 'standard',
            'schedule' => true,
            'reconciled' => false,
        ]);

    $page = visit(route('transaction.open', ['action' => 'replace', 'transaction' => $transaction->id]));
    $this->waitUntil($page, "document.querySelector('#transaction_schedule_current') && document.querySelector('#transaction_schedule_original')");
    $page->assertVisible('#transaction_schedule_current')
        ->assertVisible('#transaction_schedule_original')
        ->clear('#schedule_end_current');
    standardStandaloneSave($page, 'show');

    $this->waitUntil($page, "location.pathname.includes('/show')");
    $newTransaction = Transaction::orderByDesc('id')->with('transactionSchedule')->first();
    expect($newTransaction->transactionSchedule->start_date->format('Y-m-d'))->toBe(now()->format('Y-m-d'))
        ->and($newTransaction->transactionSchedule->next_date->format('Y-m-d'))->toBe(now()->format('Y-m-d'))
        ->and($transaction->fresh('transactionSchedule')->transactionSchedule->next_date)->toBeNull();
})->group('critical');

/*
 * Not in the Dusk file: tag creation (spec FR-6) and the category's select-on-close (spec FR-1 item 8, owner review R2).
 * The position of the create option (owner review R1) is deliberately not asserted.
 */

it('creates a new tag and keeps existing ones in a transaction item', function () {
    $existingTag = $this->user->tags()->firstWhere('name', 'Kids');

    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneFillWithdrawal(standardStandaloneReady($page));
    $tagSelectId = $this->tomSelectIdByTestId($page, 'transaction-item-tags-0');

    // An existing tag's name, in any case, is not offered for creation
    $this->searchTomSelect($page, $tagSelectId, 'kids');
    $page->assertNotPresent("#{$tagSelectId}-ts-dropdown .create");
    $this->chooseTomSelectOption($page, $tagSelectId, 'Kids', 'Kids');

    // A new name is offered as "<name> (new)" and selected as its text
    $this->searchTomSelect($page, $tagSelectId, 'Brand new tag');
    $page->assertSeeIn("#{$tagSelectId}-ts-dropdown .create", 'Brand new tag (new)')
        ->click("#{$tagSelectId}-ts-dropdown .create");
    $this->assertTomSelectValues($page, $tagSelectId, [$existingTag->id, 'Brand new tag']);

    standardStandaloneSave($page, 'show');
    $this->waitUntil($page, "location.pathname.includes('/show')");

    $tags = Transaction::orderByDesc('id')->first()->transactionItems()->first()->tags;
    expect($tags->pluck('name')->sort()->values()->all())->toBe(['Brand new tag', 'Kids'])
        ->and($tags->firstWhere('name', 'Kids')->id)->toBe($existingTag->id);
})->group('critical');

it('does not select the highlighted item category when the dropdown closes by Tab or click-away', function () {
    $page = visit(route('transaction.create', ['type' => 'standard']));
    standardStandaloneReady($page);

    // Tab away from a search
    $firstSelectId = $this->addTransactionItem($page);
    $this->searchTomSelect($page, $firstSelectId, 'Groceries');
    $page->keys("#{$firstSelectId} + .ts-wrapper .dropdown-input", 'Tab');
    $this->waitUntil($page, "!document.querySelector('#{$firstSelectId}').tomselect.isOpen");
    $this->assertTomSelectValues($page, $firstSelectId, []);

    // Click away from a search
    $secondSelectId = $this->addTransactionItem($page);
    $this->searchTomSelect($page, $secondSelectId, 'Groceries');
    $page->click('#transaction_amount_from');
    $this->waitUntil($page, "!document.querySelector('#{$secondSelectId}').tomselect.isOpen");
    $this->assertTomSelectValues($page, $secondSelectId, []);
})->group('critical');

it('shows the state of the duplicate check, and leaves out the source of a clone', function () {
    $status = fn (string $state) => "document.querySelector('[dusk=\"duplicate-check-status\"]')?.dataset.status === '{$state}'";

    $page = standardStandaloneReady(visit(route('transaction.create', ['type' => 'standard'])));
    $this->waitUntil($page, $status('incomplete'));
    $this->waitForTextIn($page, '[dusk="duplicate-check-status"]', 'Waiting for: account, payee, amount');
    $page->assertDontSeeIn('[dusk="duplicate-check-status"]', 'date');

    // Hidden for schedules, which are not checked
    $page->click('[dusk="checkbox-transaction-schedule"]');
    $this->waitUntil($page, "!document.querySelector('[dusk=\"duplicate-check-status\"]')");
    $page->click('[dusk="checkbox-transaction-schedule"]');
    $this->waitUntil($page, $status('incomplete'));

    // An amount the demo data does not contain (the amount is only taken over when the field loses focus)
    $this->chooseTomSelectOption($page, 'account_from', 'Cash account EUR', 'Cash account EUR');
    $this->chooseTomSelectOption($page, 'account_to', 'Auchan', 'Auchan');
    $page->assertSeeIn('[dusk="duplicate-check-status"]', 'Waiting for: amount')
        ->assertScript("document.querySelectorAll('[dusk=\"transaction-validation\"] .progress-bar').length", 1);
    $page->type('#transaction_amount_from', '98765.43')->keys('#transaction_amount_from', 'Tab');
    $this->waitUntil($page, $status('done'));
    $page->assertSeeIn('[dusk="duplicate-check-status"]', 'No duplicates found')
        ->assertMissing('[dusk="duplicate-warning"]');

    // make() + save() instead of create(), to skip the afterCreating callback that adds random items
    $transaction = Transaction::factory()
        ->for($this->user)
        ->for(
            TransactionDetailStandard::factory()->create([
                'account_from_id' => AccountEntity::where('user_id', $this->user->id)->where('name', 'Cash account EUR')->sole()->id,
                'account_to_id' => AccountEntity::where('user_id', $this->user->id)->where('name', 'Auchan')->sole()->id,
                'amount_from' => 98765.43,
                'amount_to' => 98765.43,
            ]),
            'config'
        )
        ->make([
            'transaction_type' => TransactionTypeEnum::WITHDRAWAL->value,
            'config_type' => 'standard',
            'date' => now()->toDateString(),
            'schedule' => false,
        ]);
    $transaction->save();

    // Re-entering the amount runs the check again
    $page->clear('#transaction_amount_from')->keys('#transaction_amount_from', 'Tab');
    $this->waitUntil($page, $status('incomplete'));
    $page->type('#transaction_amount_from', '98765.43')->keys('#transaction_amount_from', 'Tab');
    $this->waitUntil($page, "document.querySelector('[dusk=\"duplicate-warning\"]')");
    $page->assertSeeIn('[dusk="duplicate-check-status"]', 'Possible duplicate found');

    $page = standardStandaloneReady(visit(route('transaction.open', ['action' => 'clone', 'transaction' => $transaction->id])));
    $this->waitUntil($page, $status('done'));
    $page->assertSeeIn('[dusk="duplicate-check-status"]', 'No duplicates found')
        ->assertMissing('[dusk="duplicate-warning"]');
});

it('shows how much of the total is allocated, and warns when it is more than the total', function () {
    $page = standardStandaloneReady(visit(route('transaction.create', ['type' => 'standard'])));
    $remainder = '[dusk="allocation-remainder"]';
    $widths = "[...document.querySelectorAll('[dusk=\"transaction-validation\"] .progress-bar')].map((bar) => Math.round(parseFloat(bar.style.width))).join()";
    $this->waitForTextIn($page, $remainder, 'Not allocated');
    $page->assertScript($widths, '0');

    // Auchan has a default category, which takes the remaining amount
    standardStandaloneFillWithdrawal($page);
    $item = '#transaction_item_container .transaction_item_row input.transaction_item_amount';
    $page->clear($item)->type($item, '40')->keys($item, 'Tab');
    $this->waitForTextIn($page, $remainder, '€60');
    $page->assertSeeIn($remainder, 'Remaining amount to')
        ->assertScript($widths, '40,60');

    $page->clear($item)->type($item, '125')->keys($item, 'Tab');
    $this->waitForTextIn($page, $remainder, 'Allocated more than the total');
    $page->assertSeeIn($remainder, '€25')
        ->assertScript($widths, '80,20');
    $page->click('#transactionFormStandard-Save');
    $this->waitForTextIn($page, '#transactionFormStandard .alert-danger', 'The items add up to more than the total amount.');

    // A deposit uses the currency of the account it goes to
    standardStandaloneSwitchType($page, 'deposit');
    $this->chooseTomSelectOption($page, 'account_to', 'Cash account USD', 'Cash account USD');
    $this->waitForTextIn($page, $remainder, '$25');

    // Hidden for transfers, which have no items
    standardStandaloneSwitchType($page, 'transfer');
    $this->waitUntil($page, "!document.querySelector('[dusk=\"transaction-validation\"]')");
});

it('shows the guided tour card until it is dismissed', function () {
    $page = standardStandaloneReady(visit(route('transaction.create', ['type' => 'standard'])));
    $this->waitUntil($page, "document.querySelector('[data-testid=\"dismiss-onboarding\"]')");
    $page->click('[data-testid="dismiss-onboarding"]');
    $this->waitUntil($page, "!document.querySelector('.transaction-form-onboarding')");

    standardStandaloneReady($page->navigate(route('transaction.create', ['type' => 'standard'])))
        ->assertMissing('.transaction-form-onboarding');
});

it('marks the item header and the footer only while they are held at the edge of the screen', function () {
    $page = standardStandaloneReady(visit(route('transaction.create', ['type' => 'standard']))->resize(1500, 700));
    for ($i = 0; $i < 12; $i++) {
        $this->addTransactionItem($page);
    }
    $scrollTo = fn (int $top) => $page->script("() => window.scrollTo({ top: {$top}, behavior: 'instant' })");

    // The marker alone does not tell whether the element is really held there
    $isAtEdge = fn (string $selector, string $edge) => "(() => {
        const element = document.querySelector('{$selector}');
        const box = element.getBoundingClientRect();
        const distance = '{$edge}' === 'top' ? box.top : innerHeight - box.bottom;

        return Math.abs(distance - parseFloat(getComputedStyle(element).{$edge})) < 1;
    })()";

    $scrollTo(0);
    $this->waitUntil($page, "document.querySelector('#transaction-form-footer[data-stuck]') && !document.querySelector('.transaction-items-header[data-stuck]')");
    $page->assertScript($isAtEdge('#transaction-form-footer', 'bottom'), true);

    $scrollTo(99999);
    $this->waitUntil($page, "document.querySelector('.transaction-items-header[data-stuck]') && !document.querySelector('#transaction-form-footer[data-stuck]')");
    $page->assertScript($isAtEdge('.transaction-items-header', 'top'), true);
});

it('keeps the checks and the buttons of the footer apart at every width', function (int $width) {
    $page = standardStandaloneReady(visit(route('transaction.create', ['type' => 'standard']))->resize($width, 800));
    $page->script("() => window.scrollTo({ top: 99999, behavior: 'instant' })");

    $this->waitUntil($page, "(() => {
        const box = (selector) => document.querySelector('#transaction-form-footer ' + selector).getBoundingClientRect();
        const summary = box('.transaction-form-summary');
        const controls = box('.transaction-form-controls');
        const lastCheck = [...document.querySelectorAll('.transaction-form-check')].at(-1).getBoundingClientRect();

        return (summary.bottom <= controls.top || Math.max(summary.right, lastCheck.right) <= controls.left)
            && box('#transactionFormStandard-Save').bottom <= innerHeight
            && document.documentElement.scrollWidth <= innerWidth;
    })()");
})->with([390, 700, 1000, 1200, 1300, 1900]);

it('saves a transaction once when Save is submitted twice', function () {
    $count = Transaction::where('user_id', $this->user->id)->count();
    $page = standardStandaloneFillWithdrawal(standardStandaloneReady(visit(route('transaction.create', ['type' => 'standard']))));

    // Both events arrive before the first request starts, so form.busy is not set yet. A scripted click does not
    // move the focus, so the amount is committed by hand first
    $page->select('[dusk="action-after-save"]', 'returnToDashboard')
        ->script("async () => { document.activeElement.blur(); await new Promise((resolve) => setTimeout(resolve, 100)); const button = document.querySelector('#transactionFormStandard-Save'); button.click(); button.click(); }");

    $this->waitUntil($page, "location.pathname === '/'");
    expect(Transaction::where('user_id', $this->user->id)->count())->toBe($count + 1);
});

it('can save again after declining the missing tag reminder', function () {
    Category::where('user_id', $this->user->id)->where('name', 'Groceries')->update(['tag_requirement' => 'required']);
    $count = Transaction::where('user_id', $this->user->id)->count();
    $page = standardStandaloneFillWithdrawal(standardStandaloneReady(visit(route('transaction.create', ['type' => 'standard']))));

    standardStandaloneSave($page, 'returnToDashboard');
    $this->waitUntil($page, "document.querySelector('.swal2-popup .swal2-cancel')");
    $page->click('.swal2-cancel');
    $this->waitUntil($page, "!document.querySelector('.swal2-popup')");
    expect(Transaction::where('user_id', $this->user->id)->count())->toBe($count);

    $page->click('#transactionFormStandard-Save');
    $this->confirmSwal($page);
    $this->waitUntil($page, "location.pathname === '/'");
    expect(Transaction::where('user_id', $this->user->id)->count())->toBe($count + 1);
});
