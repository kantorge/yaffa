<?php

use App\Models\Transaction;
use App\Models\User;

/*
 * The pages loading GET /api/v1/transactions ask before loading more transactions than the limit.
 */

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($this->user);
    config(['yaffa.transaction_search_limit' => 1]);

    $transactions = Transaction::where('user_id', $this->user->id)
        ->where('schedule', false)->where('transaction_type', 'withdrawal')
        ->with(['config', 'transactionItems.category'])->get();
    $mostUsed = fn (string $path) => $transactions->countBy($path)->sortDesc()->keys()->first();

    $dates = ['date_from' => '2000-01-01', 'date_to' => now()->toDateString()];
    // Relative: the test server's address is not known yet
    $this->urls = [
        'find transactions' => route('reports.transactions', $dates, false),
        'payee' => route('account-entity.show', $mostUsed('config.account_to_id'), false),
        'category' => route('categories.show', $mostUsed('transactionItems.0.category_id'), false),
        'account' => route('account-entity.show', ['account_entity' => $mostUsed('config.account_from_id')] + $dates, false),
    ];
});

it('asks before loading too many transactions', function (string $name, bool $hasTabs) {
    $table = $hasTabs ? "$('#tab-transaction-list .dt-scroll-body table')" : "$('#historyTable')";
    $rows = "{$table}.DataTable().rows().count()";
    $noticeShown = "document.querySelector('#transactionsNotLoaded')?.offsetParent != null";

    $page = visit($this->urls[$name]);
    if (in_array($name, ['payee', 'category'])) {
        // Clearing the default range requests the whole history
        $this->waitUntil($page, "document.querySelector('#dateRangeFilterClear')");
        $page->click('#dateRangeFilterClear');
    }

    // Declined: a notice instead of empty totals
    $this->waitUntil($page, "document.querySelector('.swal2-confirm')?.textContent === 'Load all'");
    $page->click('.swal2-cancel');
    $this->waitUntil($page, $noticeShown);
    $page->assertScript($rows, 0);

    // Accepted on the next request
    $page->select($name === 'account' ? '#accountDatePresets' : '#dateRangeFilterPresets', 'previous365Days');
    if ($name === 'find transactions') {
        $page->click('button[name=reload]');
    } elseif ($name === 'account') {
        $page->click('#accountDateUpdate');
    }
    $this->confirmSwal($page);
    $this->waitUntil($page, "{$rows} > 1", 30_000);
    $page->assertScript($noticeShown, false)->assertNoJavaScriptErrors();
})->with([
    'find transactions' => ['find transactions', true],
    'payee' => ['payee', true],
    'category' => ['category', true],
    'account' => ['account', false],
]);
