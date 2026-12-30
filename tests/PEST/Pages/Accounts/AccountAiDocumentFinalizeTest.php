<?php

use App\Models\AccountEntity;
use App\Models\AiDocument;
use App\Models\Transaction;
use App\Models\User;

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($this->user);

    $this->account = AccountEntity::where('user_id', $this->user->id)->where('name', 'Cash account EUR')->firstOrFail();
    $this->payee = AccountEntity::where('user_id', $this->user->id)->where('name', 'Auchan')->firstOrFail();

    $this->document = AiDocument::factory()->for($this->user)->readyForReview()->withDraft([
        'schema_version' => 2,
        'config_type' => 'standard',
        'transaction_type' => 'withdrawal',
        'date' => now()->toDateString(),
        'config' => [
            'account_from_id' => $this->account->id,
            'account_to_id' => $this->payee->id,
            'amount_from' => '123',
            'amount_to' => '123',
        ],
        'transaction_items' => [],
        'raw' => ['document_kind' => 'receipt'],
    ])->create();
});

/**
 * Opens the document's context menu in the account page's AI document card and finalizes it in the modal.
 */
function finalizeFromAccountPage(object $test, object $page): void
{
    $test->waitUntil($page, "document.querySelector('#ai-document-table .hover-icon')");
    $page->click('#ai-document-table .hover-icon');

    $test->waitUntil($page, "[...document.querySelectorAll('.dropdown-menu .dropdown-item')].some((item) => item.textContent.includes('Finalize transaction'))");
    $page->script("() => [...document.querySelectorAll('.dropdown-menu .dropdown-item')].find((item) => item.textContent.includes('Finalize transaction')).click()");

    $test->waitUntil($page, "document.querySelector('#modal-transaction-form-standard.show #transaction_amount_from')?.value === '123'");
    $page->click('#transactionFormStandard-Save');

    $test->waitUntil($page, "document.querySelector('.toast-container')?.textContent.includes('Transaction added')");
}

/**
 * Waits until a finished load left the card without documents; it is also hidden while loading.
 */
function waitUntilCardIsHidden(object $test, object $page): void
{
    $test->waitUntil($page, "(() => { const card = document.querySelector('#ai-document-table').closest('[data-loaded]'); return card.dataset.loaded === 'true' && card.offsetParent === null; })()");
}

it('finalizes an open AI document from the account page and removes it from the card', function () {
    $page = visit(route('account-entity.show', $this->account->id));

    finalizeFromAccountPage($this, $page);

    // The card disappears with its only document
    waitUntilCardIsHidden($this, $page);

    expect($this->document->fresh()->status)->toBe('finalized')
        ->and(Transaction::where('ai_document_id', $this->document->id)->exists())->toBeTrue();
})->group('critical');

it('does not link a later new transaction to the finalized document', function () {
    $page = visit(route('account-entity.show', $this->account->id));

    finalizeFromAccountPage($this, $page);
    $this->waitUntil($page, "!document.querySelector('#modal-transaction-form-standard.show')");

    // A plain new transaction opens the same modal, which must forget the document
    $page->click('#create-standard-transaction-button');
    $this->waitUntil($page, "document.querySelector('#modal-transaction-form-standard.show') && document.querySelector('#account_to')?.tomselect");
    $this->chooseTomSelectOption($page, 'account_to', 'Auchan', 'Auchan');
    $page->type('#transaction_amount_from', '45');
    $page->click('#transactionFormStandard-Save');

    // A save carrying the closed document's id would be refused, keeping the modal open
    $this->waitUntil($page, "!document.querySelector('#modal-transaction-form-standard.show')");

    $latest = Transaction::where('user_id', $this->user->id)->latest('id')->firstOrFail();
    expect($latest->ai_document_id)->toBeNull()
        ->and(Transaction::where('ai_document_id', $this->document->id)->count())->toBe(1);
})->group('extended');

it('reloads the card after dismissing a document, until none are left', function () {
    $other = $this->document->replicate();
    $other->save();

    $page = visit(route('account-entity.show', $this->account->id));

    $rows = "document.querySelectorAll('#ai-document-table tbody .hover-icon').length";
    $dismissItem = "[...document.querySelectorAll('.dropdown-menu .dropdown-item')].find((item) => item.textContent.includes('Dismiss') && item.offsetParent !== null)";

    foreach ([2, 1] as $remaining) {
        $this->waitUntil($page, "{$rows} === {$remaining}");
        $page->click('#ai-document-table tbody tr:first-child .hover-icon');
        $this->waitUntil($page, "!!{$dismissItem}");
        $page->script("() => {$dismissItem}.click()");
    }

    waitUntilCardIsHidden($this, $page);

    expect($this->document->fresh()->status)->toBe('dismissed')
        ->and($other->fresh()->status)->toBe('dismissed');
})->group('extended');

it('keeps the result of a row action when the reload after it fails', function () {
    $page = visit(route('account-entity.show', $this->account->id));

    $this->waitUntil($page, "document.querySelector('#ai-document-table .hover-icon')");
    $page->script("() => { window.axios.get = () => Promise.reject(new Error('Simulated failure')); }");
    $page->click('#ai-document-table .hover-icon');

    $dismissItem = "[...document.querySelectorAll('.dropdown-menu .dropdown-item')].find((item) => item.textContent.includes('Dismiss'))";
    $this->waitUntil($page, "!!{$dismissItem}");
    $page->script("() => {$dismissItem}.click()");

    $this->waitUntil($page, "document.querySelector('.toast-container')?.textContent.includes('Simulated failure')");
    $this->waitUntil($page, "document.querySelector('#ai-document-table').closest('[data-loaded=\"true\"]')?.offsetParent");
    $this->waitForTextIn($page, '#ai-document-table tbody', 'Dismissed');
})->group('extended');

it('finalizes in the full page form on small screens', function () {
    $page = visit(route('account-entity.show', $this->account->id))->resize(800, 900);

    $this->waitUntil($page, "document.querySelector('#ai-document-table .hover-icon')");
    $page->click('#ai-document-table .hover-icon');

    $finalizeItem = "[...document.querySelectorAll('.dropdown-menu .dropdown-item')].find((item) => item.textContent.includes('Finalize transaction'))";
    $this->waitUntil($page, "!!{$finalizeItem}");
    $page->script("() => {$finalizeItem}.click()");

    $this->waitUntil($page, "location.pathname.endsWith('/create-from-draft') && document.querySelector('#transaction_amount_from')?.value === '123'");
})->group('extended');
