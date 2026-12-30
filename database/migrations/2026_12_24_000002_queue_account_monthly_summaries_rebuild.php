<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Account monthly summary rows are now stored per flow (income, expense, transfer, investment) and
 * the current month's budgets count only their unspent part. Existing rows only get this from a
 * recalculation, so queue one for every user. It only dispatches queue batches, so the migration
 * stays fast; the batches run once a queue worker is up.
 *
 * Nothing to undo: the recalculation only rewrites derived data.
 */
return new class () extends Migration {
    public function up(): void
    {
        // Nothing to rebuild on a fresh installation
        if (!DB::table('account_monthly_summaries')->exists()) {
            return;
        }

        try {
            Artisan::call('app:cache:account-monthly-summaries');
        } catch (Throwable $e) {
            // e.g. the queue backend is not reachable during deployment: the nightly run covers it,
            // and a failed rebuild must not block the migration
            report($e);
        }
    }

    public function down(): void
    {

    }
};
