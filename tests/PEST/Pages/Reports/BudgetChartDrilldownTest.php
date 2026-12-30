<?php

use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;

// The drill-down tables are driven directly by budgetChart()'s own contributing-rows data (FR-7),
// not by a separate getScheduledItems() request
it('lists the contributing budget and schedule rows, and opens the budget quick view', function () {
    $user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($user);

    $category = Category::factory()->for($user)->create(['name' => 'Drilldown Test Category']);
    Budget::factory()->create([
        'user_id' => $user->id,
        'category_id' => $category->id,
        'account_id' => null,
        'transaction_type' => 'withdrawal',
        'amount' => 321,
        'frequency' => 'MONTHLY',
        'interval' => 1,
        'start_date' => now()->subDay(),
        'end_date' => null,
        'count' => null,
    ]);

    /** @var Transaction $transaction */
    $transaction = Transaction::factory()->for($user)->withdrawal_schedule($user)->create();
    $transaction->transactionItems()->delete();
    $transaction->transactionItems()->create(['category_id' => $category->id, 'amount' => 111]);
    $transaction->config()->update(['amount_from' => 111, 'amount_to' => 111]);
    $transaction->transactionSchedule->update([
        'start_date' => now()->subDay(),
        'next_date' => now()->addWeek(),
        'end_date' => null,
        'count' => null,
        'interval' => 1,
        'frequency' => 'MONTHLY',
    ]);

    $page = visit(route('reports.budgetchart'));
    // #reload is enabled until the category tree is ready, so it doesn't show that there is something to select
    $this->waitUntil($page, "document.querySelector('#all') && document.querySelector('#categoryTree .jstree-node')");
    $page->click('#all');
    $this->waitUntil($page, "document.querySelector('#reload:not([disabled])')");
    $page->click('#reload');

    $this->waitUntil($page, 'Array.isArray(window.chart?.data) && window.chart.data.length > 0', 20000);
    $this->waitForTextIn($page, '#table', 'Drilldown Test Category');
    $this->waitForTextIn($page, '#scheduleTable', 'Drilldown Test Category');

    // Amounts are currency-formatted, and the decimals and symbol depend on the seeded base currency,
    // so only the number is checked. "month" is the cadence column, rendered by rrule.js's toText() (FR-5).
    $page->assertSeeIn('#table', 'No account')
        ->assertSeeIn('#table', '321')
        ->assertSeeIn('#table', 'month')
        ->assertSeeIn('#scheduleTable', '111')
        ->assertSeeIn('#scheduleTable', 'month')
        ->click('#table [data-view-budget]');

    $this->waitUntil($page, "document.querySelector('#modal-budget-quickview.show')");
    $page->assertSeeIn('#modal-budget-quickview', 'Drilldown Test Category')
        ->assertSeeIn('#modal-budget-quickview', '321')
        ->assertSeeIn('#modal-budget-quickview', 'every month')
        ->assertNoJavaScriptErrors();
})->group('extended');
