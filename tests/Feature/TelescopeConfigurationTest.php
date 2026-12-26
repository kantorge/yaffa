<?php

use Illuminate\Console\Scheduling\Schedule;
use Laravel\Telescope\EntryType;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;

it('keeps log entries and drops noise outside of the local environment', function () {
    $filter = end(Telescope::$filterUsing);

    expect($filter(IncomingEntry::make([])->type(EntryType::LOG)))->toBeTrue()
        ->and($filter(IncomingEntry::make([])->type(EntryType::CACHE)))->toBeFalse();
});

it('hides secrets from the recorded entries', function () {
    expect(Telescope::$hiddenRequestParameters)->toContain('password', 'current_password', '2fa_code', 'api_key')
        ->and(Telescope::$hiddenRequestHeaders)->toContain('authorization', 'cookie')
        ->and(Telescope::$hiddenResponseParameters)->toContain('token', 'recovery_codes');
});

it('prunes old entries even when Telescope is disabled', function () {
    config(['yaffa.runs_scheduler' => true, 'telescope.enabled' => false]);
    require base_path('routes/console.php');

    $commands = collect(app(Schedule::class)->events())->pluck('command')->implode("\n");

    expect($commands)->toContain('telescope:prune --hours=168');
});
