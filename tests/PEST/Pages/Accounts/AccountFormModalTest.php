<?php

use App\Models\AccountEntity;
use App\Models\User;
use Illuminate\Foundation\Http\Events\RequestHandled;

use function Amp\delay;

/*
 * Accounts are added and edited in one modal (AccountForm.vue): from the account list, the account page
 * and the cash plan. The old create/edit pages redirect to the list with ?create=1 / ?edit={id}.
 */

const ACCOUNT_MODAL_OPEN = "document.querySelector('#accountFormModal').classList.contains('show')";

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->user->update(['language' => 'en']);
    $this->actingAs($this->user);
    $this->account = AccountEntity::factory()->asAccount($this->user)->create(['name' => 'Modal account', 'active' => true]);
    $this->account->config->update(['opening_balance' => '1234.5', 'cash_band_min' => 100, 'cash_band_max' => 1000]);
});

it('adds an account from the list without a reload', function () {
    $page = visit(route('account-entity.index', ['type' => 'account']));
    $page->script('() => { window.__noReload = true; }');

    $page->click('#button-new-account');
    $this->waitUntil($page, ACCOUNT_MODAL_OPEN);

    // A missing opening balance is refused, and the modal stays open with the error
    $page->type('#accountFormModal-name', 'Brand new account')
        ->click('#accountFormModal button[type=submit]');
    $this->waitUntil($page, "document.querySelector('#accountFormModal .invalid-feedback, #accountFormModal .alert-danger')");

    $page->type('#accountFormModal-opening_balance', '100+50')
        ->click('#accountFormModal button[type=submit]');
    $this->waitUntil($page, "window.accounts.some((account) => account.name === 'Brand new account') && !" . ACCOUNT_MODAL_OPEN);
    $this->waitForTextIn($page, '#table tbody', 'Brand new account');

    $page->assertScript('window.__noReload', true)->assertNoJavaScriptErrors();
    $created = $this->user->accounts()->where('name', 'Brand new account')->firstOrFail();
    expect($created->config->opening_balance->getAmount()->toFloat())->toBe(150.0);
});

it('opens the edit deep link with the stored values and updates the row', function () {
    $page = visit(route('account-entity.edit', ['account_entity' => $this->account->id]));
    $this->waitUntil($page, ACCOUNT_MODAL_OPEN);

    $page->assertQueryStringMissing('edit')
        ->assertValue('#accountFormModal-name', 'Modal account')
        ->assertValue('#accountFormModal-opening_balance', '1234.5')
        ->assertValue('#accountFormModal-currency_id', (string) $this->account->config->currency_id)
        ->assertScript("document.querySelector('#accountFormModal [data-testid=accountFormModal-band]').textContent.includes('1,000') || document.querySelector('#accountFormModal [data-testid=accountFormModal-band]').textContent.includes('1000')", true)
        ->type('#accountFormModal-name', 'Renamed account')
        ->click('#accountFormModal button[type=submit]');

    $this->waitForTextIn($page, '#table tbody', 'Renamed account');
    $page->assertNoJavaScriptErrors();
    expect($this->account->fresh()->name)->toBe('Renamed account');
});

it('edits the account on its own page and shows the new name', function () {
    $page = visit(route('account-entity.show', ['account_entity' => $this->account->id]));
    $page->click('#button-edit-account');
    $this->waitUntil($page, ACCOUNT_MODAL_OPEN);

    $page->type('#accountFormModal-name', 'Shown account')
        ->click('#accountFormModal button[type=submit]');

    $this->waitForTextIn($page, 'h1, .content-header, body', 'Account details for "Shown account"');
    $page->assertNoJavaScriptErrors();
});

it('stays open while a save is pending, and asks before discarding changes otherwise', function () {
    // Hold the save back until the dismissals have been tried
    $release = false;
    $this->app['events']->listen(RequestHandled::class, function (RequestHandled $event) use (&$release) {
        while (!$release && $event->request->isMethod('PATCH')) {
            delay(0.05);
        }
    });

    $page = visit(route('account-entity.edit', ['account_entity' => $this->account->id]));
    $this->waitUntil($page, ACCOUNT_MODAL_OPEN);

    $dismiss = "() => coreui.Modal.getInstance(document.querySelector('#accountFormModal')).hide()";
    $page->type('#accountFormModal-name', 'Slowly saved account')->script($dismiss);
    $this->waitUntil($page, "document.querySelector('.swal2-cancel')");
    $page->click('.swal2-cancel');
    $this->waitUntil($page, "!document.querySelector('.swal2-container')");

    $page->click('#accountFormModal button[type=submit]');
    $this->waitUntil($page, "document.querySelector('#accountFormModal .btn-close').disabled");
    $page->script($dismiss);
    $page->assertScript(ACCOUNT_MODAL_OPEN, true)
        ->assertScript("document.querySelector('.swal2-container') === null", true);

    $release = true;
    $this->waitUntil($page, '!' . ACCOUNT_MODAL_OPEN);
    $this->waitForTextIn($page, '#table tbody', 'Slowly saved account');
    $page->assertNoJavaScriptErrors();
});
