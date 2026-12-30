<?php

use App\Models\Transaction;
use App\Models\TransactionSchedule;
use App\Models\User;

// new Date('YYYY-MM-DD') is midnight in UTC, which is still the previous day west of UTC. The dates must be
// parsed as local dates (parseIsoDate()), so the browser has to run in such a timezone to show the bug.
it('keeps the calendar date of a schedule west of UTC', function (string $field, string $date) {
    $user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($user);
    $account = $user->accounts()->where('name', 'Cash account EUR')->firstOrFail();

    /** @var Transaction $transaction */
    $transaction = Transaction::factory()->withdrawal_schedule($user)->create(['user_id' => $user->id]);
    TransactionSchedule::where('transaction_id', $transaction->id)->update([
        'next_date' => $date,
        $field => $date,
        'automatic_recording' => false,
    ]);
    // The schedule is only listed on the page of its own account
    $transaction->config->update([
        'account_from_id' => $account->id,
        'account_to_id' => $user->payees()->firstOrFail()->id,
    ]);

    $page = visit(route('account-entity.show', ['account_entity' => $account->id]))
        ->withTimezone('America/New_York');
    $this->waitUntil($page, "document.querySelector('#scheduleTable tbody tr[data-id=\"{$transaction->id}\"]')");

    $page->assertScript('Intl.DateTimeFormat().resolvedOptions().timeZone', 'America/New_York')
        ->assertScript("(() => {
            const rows = $('#scheduleTable').DataTable().rows().data().toArray();
            const date = rows.find((row) => row.id === {$transaction->id}).transaction_schedule.{$field};
            return [date.getFullYear(), date.getMonth() + 1, date.getDate()];
        })()", array_map('intval', explode('-', $date)))
        ->assertNoJavaScriptErrors();
})->with([
    'next date' => ['next_date', '2035-07-15'],
    // A shift would also change the month
    'start date' => ['start_date', '2035-03-01'],
])->group('critical');
