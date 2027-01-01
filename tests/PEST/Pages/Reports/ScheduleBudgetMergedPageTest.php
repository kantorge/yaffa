<?php

use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;

it('lists schedules and budgets in one table, with a row type filter and a new budget modal', function () {
    $user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($user);

    /** @var Transaction $transaction */
    $transaction = Transaction::factory()->for($user)->withdrawal_schedule($user)->create();
    $transaction->transactionSchedule->update([
        'start_date' => now()->subDay(),
        'next_date' => now()->addWeek(),
        'end_date' => null,
        'count' => null,
        'interval' => 1,
        'frequency' => 'MONTHLY',
    ]);

    $category = Category::factory()->for($user)->create(['name' => 'Merged Page Groceries']);
    $budget = Budget::factory()->create([
        'user_id' => $user->id,
        'category_id' => $category->id,
        'account_id' => null,
        'transaction_type' => 'withdrawal',
        'amount' => 250,
        'frequency' => 'MONTHLY',
        'interval' => 1,
        'start_date' => now()->subDay(),
        'end_date' => null,
        'count' => null,
    ]);

    $page = visit(route('report.schedules'));
    $this->waitUntil($page, "document.querySelector('#table tbody tr[data-id=\"{$transaction->id}\"][data-row-type=\"schedule\"]')");
    $this->waitUntil($page, "document.querySelector('#table tbody tr[data-id=\"{$budget->id}\"][data-row-type=\"budget\"]')");

    // The row type filter replaced the separate "Schedule" and "Budget" yes/no filters
    $page->assertNotPresent('[dusk="button-group-table-filter-schedule"]')
        ->assertPresent('[dusk="button-group-table-filter-row-type"]')
        ->click('#button-new-budget');

    $this->waitUntil($page, "document.querySelector('#newBudgetModal.show')");
    // Tom Select hides the original <select>, so check the control that the user sees
    $page->assertVisible('#newBudgetModal-category_id + .ts-wrapper')
        ->assertVisible('#newBudgetModal-account_id + .ts-wrapper')
        ->assertVisible('#newBudgetModal-transaction_type_withdrawal')
        ->assertVisible('#newBudgetModal-transaction_type_deposit')
        ->assertVisible('#newBudgetModal-amount')
        ->assertVisible('#newBudgetModal-comment')
        ->assertNoJavaScriptErrors();
})->group('extended');
