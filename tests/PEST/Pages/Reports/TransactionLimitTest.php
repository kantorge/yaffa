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
    $loadRange = function (object $page, string $preset) use ($name) {
        $page->select($name === 'account' ? '#accountDatePresets' : '#dateRangeFilterPresets', $preset);
        if ($name === 'find transactions') {
            $page->click('button[name=reload]');
        } elseif ($name === 'account') {
            $page->click('#accountDateUpdate');
        }
    };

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
    if ($hasTabs) {
        $page->assertMissing('#tab-summary table');

        // Only the notice takes up space, whichever tab is open
        $height = "document.querySelector('.left-control-panel-toggle-card').offsetHeight";
        $summaryHeight = $page->script("() => {$height}");
        foreach ($page->script("() => [...document.querySelectorAll('.nav-link[id^=nav-]')].map((tab) => tab.id).reverse()") as $tabId) {
            $page->click("#{$tabId}");
            $this->waitUntil($page, "document.querySelector('#{$tabId}'.replace('nav-', 'tab-')).matches('.active.show')");
            $page->assertScript($height, $summaryHeight);
        }
        $page->assertScript("document.querySelector('#tab-summary').parentElement.offsetHeight", 0);
    }

    // A broken response is an error, not an empty result: the notice stays
    $page->script("() => { window.realGet = axios.get; axios.get = () => Promise.resolve({ data: '{\"data\":[{' }); }");
    $loadRange($page, 'previous180Days');
    $this->waitForTextIn($page, '.toast-body', 'Invalid response');
    $page->assertScript($noticeShown, true);
    if ($hasTabs) {
        $page->assertMissing('#tab-summary table');
    }
    $page->script('() => { axios.get = window.realGet; }');

    // Accepted on the next request
    $loadRange($page, 'previous365Days');
    $this->confirmSwal($page);
    $this->waitUntil($page, "{$rows} > 1", 30_000);
    $page->assertScript($noticeShown, false)->assertNoJavaScriptErrors();
    if ($hasTabs) {
        $page->assertVisible('#tab-summary table');
    }
})->with([
    'find transactions' => ['find transactions', true],
    'payee' => ['payee', true],
    'category' => ['category', true],
    'account' => ['account', false],
])->group('extended');
