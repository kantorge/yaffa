<?php

use App\Console\Commands\CalculateAccountMonthlySummaries;
use App\Console\Commands\CalculateTransactionScheduleActiveFlags;
use App\Console\Commands\CleanupOldAiDocumentFiles;
use App\Console\Commands\ExpireAiDocumentItemization;
use App\Console\Commands\GetCurrencyRates;
use App\Console\Commands\GetInvestmentPrices;
use App\Console\Commands\MergeStandardTransactionItems;
use App\Console\Commands\ProcessAiDocuments;
use App\Console\Commands\RecalculatePayeeProfiles;
use App\Console\Commands\RecordScheduledTransactions;
use App\Jobs\GoogleDriveMonitorJob;
use Illuminate\Support\Facades\Schedule;

// Potentially, the app can be separated into a main container and a worker container
// We can control, if the scheduled commands need to be run in a given container
if (config('yaffa.runs_scheduler')) {

    // Recalculate the active flags for transaction schedules and budgets every day
    Schedule::command(CalculateTransactionScheduleActiveFlags::class)->dailyAt('00:00');

    // Run the command to record scheduled transactions
    // This can also modify the active flag of the schedule, handled by the TransactionSchedule model
    Schedule::command(RecordScheduledTransactions::class)->dailyAt('00:05');

    // Run the currency rate retrieval command
    Schedule::command(GetCurrencyRates::class)->dailyAt('04:00');

    // Run the investment price retrieval command
    Schedule::command(GetInvestmentPrices::class)->dailyAt('04:15');

    // Merge standard transaction items for users with the auto-merge setting enabled
    // Run daily at 03:00 to consolidate any items that may have been missed
    Schedule::command(MergeStandardTransactionItems::class)->dailyAt('03:00');

    // Recalculate account monthly summaries daily
    // TODO: chain this command with the investment price retrieval command
    Schedule::command(CalculateAccountMonthlySummaries::class)->dailyAt('05:00');

    // Only in sandbox mode - reset the sandbox database at 2am UTC on Monday, Wednesday, and Friday
    // This should be a balance between keeping the data fresh and allowing users to experiment with it
    if (config('yaffa.sandbox_mode')) {
        Schedule::command('app:sandbox:reset-database')->weeklyOn([1, 3, 5], '02:00');
    }

    // Redis cache cleanup
    Schedule::command('cache:prune-stale-tags')->hourly();

    // Google Drive monitoring job - schedule will be determined by the job itself
    Schedule::job(new GoogleDriveMonitorJob())->everyMinute();

    // Process AI documents ready for processing
    Schedule::command(ProcessAiDocuments::class)->everyMinute();

    // Apply the AI document retention policy (does nothing unless retention days are configured)
    Schedule::command(CleanupOldAiDocumentFiles::class)->dailyAt('03:30');

    // Documents that waited too long for their receipt go to review
    Schedule::command(ExpireAiDocumentItemization::class)->dailyAt('03:45');

    // Safety net for payee profiles: covers the paths that fire no transaction event (schedule recording, reconcile)
    Schedule::command(RecalculatePayeeProfiles::class)->dailyAt('02:30');

    // Batch job cleanup
    // Unfinished batches never get a finished_at, so the default retention (finished batches
    // only) never touches orphaned/stuck ones - prune those explicitly too, but with a window
    // generous enough (24h) that a batch which is merely slow (not actually stuck) never has its
    // job_batches row deleted while still genuinely in progress.
    Schedule::command('queue:prune-batches', ['--unfinished' => 24])->daily();

    // Prune expired personal access tokens
    Schedule::command('sanctum:prune-expired', ['--hours' => 24])->daily();

    // Forget idempotency keys once retries are no longer expected
    Schedule::call(fn () => App\Models\IdempotencyKey::query()
        ->where('created_at', '<', now()->subDays(config('yaffa.idempotency_retention_days')))
        ->delete())->daily()->name('prune-idempotency-keys');

    // Keep the Laravel Telescope entries clean. Runs even if Telescope is disabled,
    // so that entries recorded earlier don't stay in the database forever.
    Schedule::command('telescope:prune --hours=168')->daily();
}
