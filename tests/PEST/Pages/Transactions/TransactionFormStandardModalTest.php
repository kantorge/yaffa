<?php

use App\Models\AccountEntity;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;

/*
 * Converted from the Dusk test of the same name (tests/Browser/Pages/Transactions), one it() per method.
 * The standard form opens in a modal from an account's page.
 */

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($this->user);
    $this->account = $this->user->accounts()->orderBy('id')->first();
});

const STANDARD_MODAL = '#modal-transaction-form-standard';

// Open the new transaction modal and wait until its presets have loaded (the isDirty() baseline is taken then)
function standardModalOpen(object $page): object
{
    // The button's click handler is bound right after this app is mounted, at the end of the page script
    test()->waitUntil($page, "document.querySelector('#account-date-range-filter').__vue_app__");
    $page->click('#create-standard-transaction-button');
    test()->waitUntil($page, "document.querySelector('" . STANDARD_MODAL . "').classList.contains('show') && document.querySelector('#transactionFormStandard').dataset.loaded === 'true'");

    return $page->assertSeeIn(STANDARD_MODAL . ' .modal-title', 'Add new transaction');
}

function standardModalIsClosed(): string
{
    return "!document.querySelector('" . STANDARD_MODAL . "').classList.contains('show')";
}

// Holds the reactivation of a payee back until window.release() is called, and counts the saves in window.saves
function holdReactivationAndCountSaves(object $page): void
{
    $page->script("() => {
        window.saves = 0;
        const { open } = XMLHttpRequest.prototype;
        XMLHttpRequest.prototype.open = function (method, url, ...rest) {
            window.saves += method.toUpperCase() === 'POST' && /\\/transactions\\/standard$/.test(url) ? 1 : 0;
            return open.call(this, method, url, ...rest);
        };
        const held = new Promise((resolve) => (window.release = resolve));
        window.axios.interceptors.request.use(async (config) => {
            if (config.method === 'patch') {
                window.reactivating = true;
                await held;
            }
            return config;
        });
        window.axios.interceptors.response.use((response) => {
            if (response.config.method === 'patch') {
                // A new task: it runs only after the promise chain of the waiting save, which ends in open()
                setTimeout(() => (window.reactivated = true));
            }
            return response;
        });
    }");
}

it('loads the standard transaction form in a modal', function () {
    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    standardModalOpen($page);

    $page->assertVisible(STANDARD_MODAL)
        ->assertVisible('#transactionFormStandard')
        ->assertVisible('#transactionFormStandard-Save')
        ->assertNotPresent('[dusk="action-after-save"]');
})->group('critical');

it('never shows the add new payee button in the modal', function () {
    $button = fn (string $side) => "#account_{$side}_container > button[data-coreui-target=\"#newPayeeModal\"]";

    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    standardModalOpen($page);
    $page->assertNotPresent($button('to'));

    $page->click('[dusk="transaction-type-deposit"]');
    $this->confirmSwal($page);
    $page->assertNotPresent($button('from'));

    // The payee side is still empty, so nothing is lost and no confirmation is asked
    $page->click('[dusk="transaction-type-transfer"]');
    $this->waitUntil($page, "document.querySelector('[dusk=\"transaction-type-transfer\"]').classList.contains('active')");
    $page->assertNotPresent('.swal2-popup')
        ->assertNotPresent($button('to'))
        ->assertNotPresent($button('from'));
})->group('critical');

it('submits a withdrawal transaction form in the modal', function () {
    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    standardModalOpen($page);

    // Account from is preset to the page's account
    $this->assertTomSelectValues($page, 'account_from', [$this->account->id]);
    $this->chooseTomSelectOption($page, 'account_to', 'Auchan', 'Auchan');
    $page->type('#transaction_amount_from', '100');

    $categorySelectId = $this->addTransactionItem($page);
    $this->chooseTomSelectOption($page, $categorySelectId, 'Groceries', Category::firstWhere('name', 'Groceries')->full_name);
    $page->type('#transaction_item_container .transaction_item_row input.transaction_item_amount', '100')
        ->click('#transactionFormStandard-Save');

    $this->waitUntil($page, standardModalIsClosed());
    $this->waitForTextIn($page, '.toast-container .toast.bg-success.show', 'Transaction added');

    $transaction = Transaction::orderByDesc('id')->first();
    expect($transaction)->not->toBeNull()
        ->and($transaction->config->amount_from->getAmount()->toFloat())->toEqual(100);
})->group('critical');

it('keeps the focus inside the transaction type confirm dialog', function () {
    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    standardModalOpen($page);

    $page->click('[dusk="transaction-type-deposit"]');
    $this->waitUntil($page, "document.querySelector('.swal2-popup')");

    // The CoreUI modal's focus trap only leaves focus alone inside elements it contains: the dialog must
    // render inside the modal, or a keyboard confirm/cancel would hit the form instead.
    $page->assertScript("!!document.activeElement?.closest('.swal2-popup')", true);

    $this->confirmSwal($page);
})->group('critical');

it('closes the modal without confirmation when the form is untouched', function () {
    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    standardModalOpen($page);

    $page->click(STANDARD_MODAL . ' .btn-close');
    $this->waitUntil($page, standardModalIsClosed());
    $page->assertNotPresent('.swal2-popup');
})->group('critical');

it('confirms discarding the changes when closing the modal with a dirty form', function () {
    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    standardModalOpen($page);

    $page->type('#standard-comment', 'dirty comment')
        ->click(STANDARD_MODAL . ' .btn-close');
    $this->confirmSwal($page);
    $this->waitUntil($page, standardModalIsClosed());
})->group('critical');

it('closes the modal with the Escape key when the form is untouched', function () {
    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    standardModalOpen($page);

    // Focus must land inside the modal on open, otherwise a bubbled Escape keydown never reaches CoreUI's
    // dismiss listener on the modal root
    $page->assertScript("!!document.activeElement?.closest('" . STANDARD_MODAL . "')", true);

    // Sent to whatever has focus, to prove the key reaches the modal through normal bubbling
    $page->keys(':focus', 'Escape');

    $this->waitUntil($page, standardModalIsClosed());
    $page->assertNotPresent('.swal2-popup');
})->group('critical');

it('confirms discarding the changes when pressing Escape with a dirty form', function () {
    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    standardModalOpen($page);

    $page->type('#standard-comment', 'dirty comment')
        ->keys(':focus', 'Escape');

    $this->confirmSwal($page);
    $this->waitUntil($page, standardModalIsClosed());
})->group('critical');

it('finds an inactive payee by its alias, reactivates it for the transaction and deactivates it again after saving', function () {
    $payee = AccountEntity::factory()->asPayee($this->user)->create([
        'name' => 'Dormant Bakery',
        'alias' => 'zzcrumbs',
        'active' => false,
    ]);

    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    standardModalOpen($page);

    // Record PATCH calls, to wait for the deactivation that follows the save
    $page->script("() => { window.__patches = []; window.axios.interceptors.response.use((r) => { if (r.config.method === 'patch') window.__patches.push(r.config.data); return r; }); }");

    // Searching by alias lists the inactive payee, labeled as such
    $this->searchTomSelect($page, 'account_to', 'zzcrumbs');
    $page->assertSeeIn('#account_to-ts-dropdown', 'Dormant Bakery')
        ->assertSeeIn('#account_to-ts-dropdown', 'inactive');
    $page->click("#account_to-ts-dropdown [data-value=\"{$payee->id}\"]");

    // Picking it reactivates it, and offers to put it back
    $this->waitUntil($page, "document.querySelector('#checkbox-deactivate-reactivated')");
    expect($payee->fresh()->active)->toBeTrue();
    $page->assertChecked('#checkbox-deactivate-reactivated');

    $page->type('#transaction_amount_from', '10')
        ->click('#transactionFormStandard-Save');
    $this->waitUntil($page, standardModalIsClosed());
    $this->waitForTextIn($page, '.toast-container .toast.bg-success.show', 'Transaction added');

    // Back to how it was
    $this->waitUntil($page, "window.__patches.includes('{\"active\":false}')");
    expect($payee->fresh()->active)->toBeFalse();
})->group('critical');

it('finds an inactive account by its alias, reactivates it for the transaction and deactivates it again after saving', function () {
    $account = AccountEntity::factory()->asAccount($this->user)->create([
        'name' => 'Dormant Vault',
        'alias' => 'zzvault',
        'active' => false,
    ]);

    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    standardModalOpen($page);

    $page->script("() => { window.__patches = []; window.axios.interceptors.response.use((r) => { if (r.config.method === 'patch') window.__patches.push(r.config.data); return r; }); }");

    $this->searchTomSelect($page, 'account_from', 'zzvault');
    $page->assertSeeIn('#account_from-ts-dropdown', 'Dormant Vault')
        ->assertSeeIn('#account_from-ts-dropdown', 'inactive');
    $page->click("#account_from-ts-dropdown [data-value=\"{$account->id}\"]");

    $this->waitUntil($page, "document.querySelector('#checkbox-deactivate-reactivated')");
    expect($account->fresh()->active)->toBeTrue();

    $this->chooseTomSelectOption($page, 'account_to', 'Auchan', 'Auchan');
    $page->type('#transaction_amount_from', '10')
        ->click('#transactionFormStandard-Save');
    $this->waitUntil($page, standardModalIsClosed());
    $this->waitForTextIn($page, '.toast-container .toast.bg-success.show', 'Transaction added');

    $this->waitUntil($page, "window.__patches.includes('{\"active\":false}')");
    expect($account->fresh()->active)->toBeFalse();
})->group('extended');

it('offers a retry when the account and payee lists fail to load, and loads them on retry', function () {
    // Fail the first usage request only, as a flaky network would
    $failed = false;
    Event::listen(RouteMatched::class, function (RouteMatched $event) use (&$failed) {
        if (! $failed && $event->route->getName() === 'api.v1.reference-data.usage') {
            $failed = true;
            abort(500);
        }
    });

    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    $this->waitUntil($page, "document.querySelector('#account-date-range-filter').__vue_app__");
    $page->click('#create-standard-transaction-button');
    $this->waitUntil($page, "document.querySelector('" . STANDARD_MODAL . "').classList.contains('show')");

    // The alert appears only once the failed request comes back
    $this->waitUntil($page, "document.querySelector('#transactionFormStandard .alert button')");
    $page->assertSee('Could not load the account, payee, category and tag lists.')
        ->click('#transactionFormStandard .alert button');

    // Once the lists are in, the form settles and the selects work
    $this->waitUntil($page, "document.querySelector('#transactionFormStandard').dataset.loaded === 'true'");
    $page->assertDontSee('Could not load the account, payee, category and tag lists.');
    $this->chooseTomSelectOption($page, 'account_to', 'Auchan', 'Auchan');
})->group('extended');

it('ranks a payee used in an earlier transaction of the same modal session', function () {
    // Active: the factory makes one payee in five inactive, and an inactive one is listed with an "inactive" badge
    $payee = AccountEntity::factory()->asPayee($this->user)->create(['name' => 'Zeta Fresh Market', 'active' => true]);

    // Which group of the account_to dropdown lists the new payee, if any
    $groupOfPayee = "(() => { const o = document.querySelector('#account_to-ts-dropdown [data-value=\"{$payee->id}\"]'); return o ? o.closest('.optgroup').querySelector('.optgroup-header').textContent.trim() : null; })()";
    $openDropdown = function ($page) {
        $page->click('#account_to + .ts-wrapper .ts-control');
        $this->waitUntil($page, "document.querySelector('#account_to').tomselect.isOpen");
    };

    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    standardModalOpen($page);

    // No history yet: not among the suggestions
    $openDropdown($page);
    expect(['Most used', 'Recent'])->not->toContain($page->script("() => {$groupOfPayee}"));
    $page->script("() => document.querySelector('#account_to').tomselect.close()");

    $this->chooseTomSelectOption($page, 'account_to', 'Zeta Fresh', 'Zeta Fresh Market');
    $page->type('#transaction_amount_from', '10')
        ->click('#transactionFormStandard-Save');
    $this->waitUntil($page, standardModalIsClosed());
    $this->waitForTextIn($page, '.toast-container .toast.bg-success.show', 'Transaction added');

    // Same page, no reload: the saved transaction already counts
    standardModalOpen($page);
    $openDropdown($page);
    expect(['Most used', 'Recent'])->toContain($page->script("() => {$groupOfPayee}"));
})->group('extended');

it('does not look for duplicates of the transaction that is just being saved', function () {
    $page = standardModalOpen(visit(route('account-entity.show', ['account_entity' => $this->account->id])));
    $this->chooseTomSelectOption($page, 'account_to', 'Auchan', 'Auchan');
    $page->script("() => {
        window.checks = 0;
        axios.interceptors.request.use((config) => {
            window.checks += config.url.includes('duplicate-check') ? 1 : 0;
            return config;
        });
        window.addEventListener('transaction-created', () => (window.savedAt = performance.now()));
    }");

    // Saved before the check that follows the last change could run
    $page->type('#transaction_amount_from', '98765.43');
    $page->script("() => {
        document.activeElement.blur();
        setTimeout(() => document.querySelector('#transactionFormStandard-Save').click());
    }");

    // The check would have been sent 500 ms after the change
    $this->waitUntil($page, 'performance.now() - window.savedAt > 1000');
    $page->assertScript('window.checks', 0);
});

it('still looks for duplicates when the save is rejected', function () {
    $page = standardModalOpen(visit(route('account-entity.show', ['account_entity' => $this->account->id])));
    $this->chooseTomSelectOption($page, 'account_to', 'Auchan', 'Auchan');
    $this->addTransactionItem($page);
    $page->type('#transaction_item_container .transaction_item_row input.transaction_item_amount', '200');

    // More is allocated than the total, which the server refuses
    $page->type('#transaction_amount_from', '100');
    $page->script("() => {
        document.activeElement.blur();
        setTimeout(() => document.querySelector('#transactionFormStandard-Save').click());
    }");

    $this->waitForTextIn($page, '#transactionFormStandard .alert-danger', 'The items add up to more than the total amount.');
    $this->waitUntil($page, "document.querySelector('[dusk=\"duplicate-check-status\"]').dataset.status === 'done'");
});

// Showing the modal is ignored while it is still fading out
function standardModalIsHidden(): string
{
    return "getComputedStyle(document.querySelector('" . STANDARD_MODAL . "')).display === 'none'";
}

it('keeps nothing of the previously opened transaction in the next one', function () {
    $category = Category::where('user_id', $this->user->id)->whereNotNull('parent_id')->firstOrFail();
    $previousPayee = AccountEntity::factory()->asPayee($this->user)->create(['name' => 'Previous Payee', 'active' => true]);
    $previousPayee->config->update(['category_id' => $category->id]);
    $nextPayee = AccountEntity::factory()->asPayee($this->user)->create(['name' => 'Next Payee', 'active' => true]);
    $nextPayee->config->update(['category_id' => null]);

    $page = standardModalOpen(visit(route('account-entity.show', ['account_entity' => $this->account->id])));
    $page->script("() => {
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (body) {
            if (typeof body === 'string' && body.includes('schedule_config')) {
                window.submitted = JSON.parse(body);
            }
            return send.call(this, body);
        };
    }");

    // A rejected save leaves its errors on the form
    $page->click('#transactionFormStandard-Save');
    $this->waitUntil($page, "document.querySelector('#transactionFormStandard .alert-danger')");
    $page->click(STANDARD_MODAL . ' .modal-header .btn-close');
    $this->waitUntil($page, standardModalIsHidden());

    // An instance of a schedule, with a payee that has a default category
    $page->script("() => window.dispatchEvent(new CustomEvent('initiateEnterInstance', { detail: { transaction: {
        id: 1, config_type: 'standard', transaction_type: 'withdrawal', date: '2026-01-31', schedule: false,
        config: { account_from_id: {$this->account->id}, account_to_id: {$previousPayee->id}, amount_from: '55.0000', amount_to: '55.0000' },
        transaction_schedule: { frequency: 'MONTHLY', interval: 3, start_date: '2026-01-31', next_date: '2026-01-31' },
    } } }))");
    $this->waitUntil($page, "document.querySelector('" . STANDARD_MODAL . "').classList.contains('show')
        && document.querySelector('#transactionFormStandard').dataset.loaded === 'true'
        && document.querySelector('#account_to').tomselect.getValue() === '{$previousPayee->id}'");
    $page->assertNotPresent('#transactionFormStandard .alert-danger');
    $this->clearTomSelect($page, 'account_to');
    $page->click(STANDARD_MODAL . ' .modal-header .btn-close');
    $this->confirmSwal($page);
    $this->waitUntil($page, standardModalIsHidden());

    standardModalOpen($page);
    $this->chooseTomSelectOption($page, 'account_to', 'Next Payee', 'Next Payee');
    $page->type('#transaction_amount_from', '10')
        ->click('#transactionFormStandard-Save');
    $this->waitUntil($page, 'window.submitted?.config.amount_from == 10');

    $submitted = $page->script('() => window.submitted');
    expect($submitted['schedule_config'])->toEqual(['frequency' => 'DAILY', 'interval' => 1])
        ->and($submitted['remaining_payee_default_category_id'])->toBeNull()
        ->and($submitted['remaining_payee_default_amount'])->toEqual(0);
})->group('extended');

it('keeps the default category of a payee when the next transaction has the same one', function () {
    $category = Category::where('user_id', $this->user->id)->whereNotNull('parent_id')->firstOrFail();
    $payee = AccountEntity::factory()->asPayee($this->user)->create(['name' => 'Repeated Payee', 'active' => true]);
    $payee->config->update(['category_id' => $category->id]);

    $page = standardModalOpen(visit(route('account-entity.show', ['account_entity' => $this->account->id])));
    $page->click(STANDARD_MODAL . ' .modal-header .btn-close');
    $this->waitUntil($page, standardModalIsHidden());

    // The same payee and amount twice in a row
    foreach (['2026-01-10', '2026-01-11'] as $date) {
        $page->script("() => window.dispatchEvent(new CustomEvent('initiateCreateFromDraft', { detail: {
            type: 'standard', action: 'create', transaction: {
                transaction_type: 'withdrawal', date: '{$date}', schedule: false,
                config: { account_from_id: {$this->account->id}, account_to_id: {$payee->id}, amount_from: 25, amount_to: 25 },
            },
        } }))");
        $this->waitUntil($page, "document.querySelector('" . STANDARD_MODAL . "').classList.contains('show')
            && document.querySelector('#transactionFormStandard').dataset.loaded === 'true'
            && document.querySelector('#standard-date').value === '{$date}'");
        $page->click('#transactionFormStandard-Save');
        $this->waitUntil($page, standardModalIsHidden());

        $items = Transaction::orderByDesc('id')->first()->transactionItems;
        expect($items)->toHaveCount(1)
            ->and($items->first()->category_id)->toBe($category->id)
            ->and($items->first()->amount->getAmount()->toFloat())->toEqual(25);
    }
})->group('extended');

it('leaves a payee reactivated for a discarded transaction active when the next one is saved', function (bool $stillInFlight) {
    $payee = AccountEntity::factory()->asPayee($this->user)->create(['name' => 'Dormant Bakery', 'active' => false]);

    $page = standardModalOpen(visit(route('account-entity.show', ['account_entity' => $this->account->id])));
    // Records the reactivation calls, and can hold them back until window.release() is called
    $page->script("() => {
        window.activeChanges = [];
        const held = new Promise((resolve) => (window.release = resolve));
        window.axios.interceptors.request.use(async (config) => {
            if (config.method === 'patch') {
                window.activeChanges.push(config.data.active);
                await (" . ($stillInFlight ? 'true' : 'false') . ' && held);
            }
            return config;
        });
    }');

    $this->searchTomSelect($page, 'account_to', 'Dormant Bakery');
    $page->click("#account_to-ts-dropdown [data-value=\"{$payee->id}\"]");
    $this->waitUntil($page, $stillInFlight
        ? 'window.activeChanges.length === 1'
        : "document.querySelector('#checkbox-deactivate-reactivated')");
    $page->click(STANDARD_MODAL . ' .modal-header .btn-close');
    $this->confirmSwal($page);
    $this->waitUntil($page, standardModalIsHidden());

    standardModalOpen($page);
    $page->script('() => window.release()');
    $this->chooseTomSelectOption($page, 'account_to', 'Auchan', 'Auchan');
    $page->assertNotPresent('#checkbox-deactivate-reactivated')
        ->type('#transaction_amount_from', '10')
        ->click('#transactionFormStandard-Save');
    $this->waitUntil($page, standardModalIsHidden());

    $page->assertScript('window.activeChanges', [true]);
    expect($payee->fresh()->active)->toBeTrue();
})->with(['already reactivated' => false, 'reactivation still in flight' => true])->group('extended');

it('restores the payee of a transaction that is still being saved when the next one is opened', function () {
    $create = fn (string $name) => AccountEntity::factory()->asPayee($this->user)->create(['name' => $name, 'active' => false]);
    [$saved, $next] = [$create('Dormant Bakery'), $create('Dormant Butcher')];
    $pick = function (object $page, AccountEntity $payee): void {
        $this->searchTomSelect($page, 'account_to', $payee->name);
        $page->click("#account_to-ts-dropdown [data-value=\"{$payee->id}\"]");
        $this->waitUntil($page, "document.querySelector('#checkbox-deactivate-reactivated')");
    };

    $page = standardModalOpen(visit(route('account-entity.show', ['account_entity' => $this->account->id])));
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
    $page->script("() => {
        window.deactivated = 0;
        window.axios.interceptors.response.use((response) => {
            window.deactivated += response.config.method === 'patch' && response.config.data === '{\"active\":false}' ? 1 : 0;
            return response;
        });
    }");

    $pick($page, $saved);
    $page->type('#transaction_amount_from', '10')
        ->click('#transactionFormStandard-Save');
    $this->waitUntil($page, 'window.saving');
    $page->click(STANDARD_MODAL . ' .modal-header .btn-close');
    $this->confirmSwal($page);
    $this->waitUntil($page, standardModalIsHidden());

    standardModalOpen($page);
    $pick($page, $next);
    $page->script('() => window.release()');
    $this->waitUntil($page, 'window.deactivated > 0');

    expect($saved->fresh()->active)->toBeFalse()
        ->and($next->fresh()->active)->toBeTrue();
    // The next transaction still has its own payee to restore
    $page->assertPresent('#checkbox-deactivate-reactivated');
})->group('extended');

it('does not save the next transaction for a discarded one that was waiting for a reactivation', function () {
    $payee = AccountEntity::factory()->asPayee($this->user)->create(['name' => 'Dormant Bakery', 'active' => false]);

    $page = standardModalOpen(visit(route('account-entity.show', ['account_entity' => $this->account->id])));
    holdReactivationAndCountSaves($page);

    $this->searchTomSelect($page, 'account_to', 'Dormant Bakery');
    $page->click("#account_to-ts-dropdown [data-value=\"{$payee->id}\"]");
    $this->waitUntil($page, 'window.reactivating');
    $page->type('#transaction_amount_from', '10')
        ->click('#transactionFormStandard-Save')
        ->click(STANDARD_MODAL . ' .modal-header .btn-close');
    $this->confirmSwal($page);
    $this->waitUntil($page, standardModalIsHidden());

    // Complete enough to be saved, but the user has not done so
    standardModalOpen($page);
    $this->chooseTomSelectOption($page, 'account_to', 'Auchan', 'Auchan');
    $page->type('#transaction_amount_from', '20');
    $page->script('() => window.release()');
    $this->waitUntil($page, 'window.reactivated');
    $page->assertScript('window.saves', 0);

    $page->click('#transactionFormStandard-Save');
    $this->waitUntil($page, standardModalIsHidden());
    $page->assertScript('window.saves', 1);
})->group('extended');

it('handles a save waiting for a reactivation once, and not at all if it is discarded', function (?string $discardWith, int $saves) {
    $payee = AccountEntity::factory()->asPayee($this->user)->create(['name' => 'Dormant Bakery', 'active' => false]);

    $page = standardModalOpen(visit(route('account-entity.show', ['account_entity' => $this->account->id])));
    holdReactivationAndCountSaves($page);

    $this->searchTomSelect($page, 'account_to', 'Dormant Bakery');
    $page->click("#account_to-ts-dropdown [data-value=\"{$payee->id}\"]");
    $this->waitUntil($page, 'window.reactivating');
    $page->type('#transaction_amount_from', '10')
        ->click('#transactionFormStandard-Save');

    if ($discardWith) {
        $page->click(STANDARD_MODAL . ' ' . $discardWith);
        $this->confirmSwal($page);
        $this->waitUntil($page, standardModalIsHidden());
    } else {
        $page->click('#transactionFormStandard-Save');
    }

    $page->script('() => window.release()');
    $this->waitUntil($page, 'window.reactivated');
    $page->assertScript('window.saves', $saves);
    $this->waitUntil($page, standardModalIsHidden());
})->with([
    'discarded with the close button' => ['.modal-header .btn-close', 0],
    'discarded with the cancel button' => ['.transaction-form-buttons .btn-secondary', 0],
    'save clicked twice' => [null, 1],
])->group('extended');
