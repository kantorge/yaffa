<?php

use App\Models\AccountEntity;
use App\Models\Investment;
use App\Models\InvestmentPrice;
use App\Models\Transaction;
use App\Models\User;

/*
 * Converted from the Dusk test of the same name (tests/Browser/Pages/Transactions), one it() per method.
 * The investment form opens in a modal from an investment account's page, with the account preset.
 */

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($this->user);
    $this->account = AccountEntity::firstWhere('name', 'Investment account USD');
});

const INVESTMENT_MODAL = '#modal-transaction-form-investment';

// Open the new investment transaction modal and wait until the account preset has loaded (the isDirty() baseline is
// taken then). Requiring an empty investment also rules out the previous opening's state when reopening.
function investmentModalOpen(object $page, AccountEntity $account): object
{
    // The button's click handler is bound right after this app is mounted, at the end of the page script
    test()->waitUntil($page, "document.querySelector('#account-date-range-filter').__vue_app__");
    $page->click('#create-investment-transaction-button');
    test()->waitUntil($page, "document.querySelector('" . INVESTMENT_MODAL . "').classList.contains('show')
        && document.querySelector('#transactionFormInvestment').dataset.loaded === 'true'
        && document.querySelector('#investment').tomselect.getValue() === ''
        && document.querySelector('#account').tomselect.getValue() === '{$account->id}'");

    return $page->assertSeeIn(INVESTMENT_MODAL . ' .modal-title', 'Add new transaction')
        ->assertSeeIn('#account + .ts-wrapper .ts-control', $account->name);
}

function investmentModalIsClosed(): string
{
    return "!document.querySelector('" . INVESTMENT_MODAL . "').classList.contains('show')";
}

it('loads the investment transaction form in a modal', function () {
    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    investmentModalOpen($page, $this->account);

    $page->assertVisible(INVESTMENT_MODAL)
        ->assertVisible('#transactionFormInvestment')
        ->assertVisible('#transactionFormInvestment-Save')
        ->assertNotPresent('[dusk="action-after-save"]');
})->group('critical');

it('submits a buy transaction form in the modal and clears the investment for the next one', function () {
    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    investmentModalOpen($page, $this->account);

    $this->chooseTomSelectOption($page, 'investment', 'Test investment USD', 'Test investment USD (TIUSD)');
    $page->select('#transaction_type', 'buy')
        ->type('#transaction_quantity', '10')
        ->type('#transaction_price', '20')
        ->type('#transaction_commission', '30')
        ->type('#transaction_tax', '40')
        ->click('#transactionFormInvestment-Save');

    $this->waitUntil($page, investmentModalIsClosed());
    $this->waitForTextIn($page, '.toast-container .toast.bg-success.show', 'Transaction added');

    $transaction = Transaction::orderByDesc('id')->first();
    expect($transaction)->not->toBeNull()
        ->and($transaction->config->quantity->toFloat())->toEqual(10)
        ->and($transaction->config->price->getAmount()->toFloat())->toEqual(20);

    // Reopened: the investment is cleared, the account is preset again
    investmentModalOpen($page, $this->account);
    $page->assertDontSeeIn('#investment + .ts-wrapper .ts-control', 'Test investment USD');
})->group('critical');

it('clears the investment after cancel', function () {
    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    investmentModalOpen($page, $this->account);

    $this->chooseTomSelectOption($page, 'investment', 'Test investment USD', 'Test investment USD (TIUSD)');

    // The form is dirty (an investment was selected), so closing asks to discard the changes
    $page->click(INVESTMENT_MODAL . ' .modal-header .btn-close');
    $this->confirmSwal($page);
    $this->waitUntil($page, investmentModalIsClosed());

    // Reopened: the investment is cleared, the account is preset again
    investmentModalOpen($page, $this->account);
    $page->assertDontSeeIn('#investment + .ts-wrapper .ts-control', 'Test investment USD');
})->group('critical');

it('closes the modal with the Escape key when the form is untouched', function () {
    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    investmentModalOpen($page, $this->account);

    // Focus must land inside the modal on open, otherwise a bubbled Escape keydown never reaches CoreUI's
    // dismiss listener on the modal root
    $page->assertScript("!!document.activeElement?.closest('" . INVESTMENT_MODAL . "')", true);

    // Sent to whatever has focus, to prove the key reaches the modal through normal bubbling
    $page->keys(':focus', 'Escape');

    $this->waitUntil($page, investmentModalIsClosed());
    $page->assertNotPresent('.swal2-popup');
})->group('critical');

it('confirms discarding the changes when pressing Escape with a dirty form', function () {
    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    investmentModalOpen($page, $this->account);

    $this->chooseTomSelectOption($page, 'investment', 'Test investment USD', 'Test investment USD (TIUSD)');
    $page->keys(':focus', 'Escape');

    $this->confirmSwal($page);
    $this->waitUntil($page, investmentModalIsClosed());
})->group('critical');

it('clears the account and its currency when the next transaction has no account', function () {
    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    investmentModalOpen($page, $this->account);
    $page->click(INVESTMENT_MODAL . ' .modal-header .btn-close');
    // Showing the modal is ignored while it is still fading out
    $this->waitUntil($page, "getComputedStyle(document.querySelector('" . INVESTMENT_MODAL . "')).display === 'none'");

    // E.g. an AI document whose account was not recognized
    $page->script("() => window.dispatchEvent(new CustomEvent('initiateCreateFromDraft', { detail: {
        type: 'investment', action: 'finalize',
        transaction: { transaction_type: 'buy', date: '2026-01-10', schedule: false, config: { account_id: null, investment_id: null } },
    } }))");
    $this->waitUntil($page, "document.querySelector('" . INVESTMENT_MODAL . "').classList.contains('show')
        && document.querySelector('#transactionFormInvestment').dataset.loaded === 'true'
        && document.querySelector('#investment-date').value === '2026-01-10'");

    $this->assertTomSelectValues($page, 'account', []);
    // The currency of the previous account no longer limits the investments
    $this->searchTomSelect($page, 'investment', 'Test investment');
    $page->assertSeeIn('#investment-ts-dropdown', 'Test investment USD')
        ->assertSeeIn('#investment-ts-dropdown', 'Test investment EUR');
})->group('extended');

// Fill in a purchase on a date without a stored price, and turn on storing its price
function investmentModalFillWithStoredPrice(object $page): Investment
{
    $investment = Investment::firstWhere('name', 'Test investment USD');
    InvestmentPrice::where('investment_id', $investment->id)->delete();

    test()->chooseTomSelectOption($page, 'investment', 'Test investment USD', 'Test investment USD (TIUSD)');
    $page->type('#transaction_quantity', '10')
        ->type('#transaction_price', '20');
    test()->waitUntil($page, "document.querySelector('#store_price_checkbox')");
    $page->click('label[for="store_price_checkbox"]');
    test()->waitUntil($page, "document.querySelector('#store_price_checkbox').checked");

    return $investment;
}

function investmentModalDiscard(object $page): void
{
    $page->click(INVESTMENT_MODAL . ' .modal-header .btn-close');
    test()->confirmSwal($page);
    // Showing the modal is ignored while it is still fading out
    test()->waitUntil($page, "getComputedStyle(document.querySelector('" . INVESTMENT_MODAL . "')).display === 'none'");
}

it('does not store the price of the next transaction because it was turned on for a discarded one', function () {
    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    investmentModalOpen($page, $this->account);
    $investment = investmentModalFillWithStoredPrice($page);
    investmentModalDiscard($page);

    $page->script("() => window.dispatchEvent(new CustomEvent('initiateCreateFromDraft', { detail: {
        type: 'investment', action: 'create', transaction: {
            transaction_type: 'buy', date: '2026-01-10', schedule: false,
            config: { account_id: {$this->account->id}, investment_id: {$investment->id}, quantity: 1, price: 2 },
        },
    } }))");
    $this->waitUntil($page, "document.querySelector('" . INVESTMENT_MODAL . "').classList.contains('show')
        && document.querySelector('#transactionFormInvestment').dataset.loaded === 'true'
        && document.querySelector('#investment-date').value === '2026-01-10'
        && document.querySelector('#store_price_checkbox')");
    $page->assertScript("document.querySelector('#store_price_checkbox').checked", false);
})->group('extended');

it('stores the price of a transaction that is still being saved when the next one is opened', function () {
    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    investmentModalOpen($page, $this->account);
    // Holds the save back until window.release() is called
    $page->script("() => {
        const { open, send } = XMLHttpRequest.prototype;
        const held = new Promise((resolve) => (window.release = resolve));
        XMLHttpRequest.prototype.open = function (method, url, ...rest) {
            this.isSave = method.toUpperCase() === 'POST' && /\\/transactions\\/(standard|investment)$/.test(url);
            return open.call(this, method, url, ...rest);
        };
        XMLHttpRequest.prototype.send = function (body) {
            if (!this.isSave) {
                return send.call(this, body);
            }
            window.saving = true;
            held.then(() => send.call(this, body));
        };
    }");
    $investment = investmentModalFillWithStoredPrice($page);
    $page->click('#transactionFormInvestment-Save');
    $this->waitUntil($page, 'window.saving');
    investmentModalDiscard($page);

    investmentModalOpen($page, $this->account);
    $page->script('() => window.release()');
    $this->waitForTextIn($page, '.toast-container .toast.bg-success.show', 'Transaction added');

    expect(InvestmentPrice::where('investment_id', $investment->id)->count())->toBe(1);
})->group('extended');
