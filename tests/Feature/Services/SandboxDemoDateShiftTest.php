<?php

use App\Models\Budget;
use App\Models\Category;
use App\Models\Investment;
use App\Models\Transaction;
use App\Models\TransactionSchedule;
use App\Models\User;
use App\Services\SandboxDemoDataExporter;
use Carbon\Carbon;
use Illuminate\Filesystem\Filesystem;

// The shift marker and the dumps go to a temporary storage directory, never to the storage of a real sandbox
beforeEach(function () {
    $this->originalStoragePath = app()->storagePath();
    $this->storagePath = sys_get_temp_dir() . '/demo-shift-test-' . uniqid();
    mkdir($this->storagePath . '/app', 0777, true);
    app()->useStoragePath($this->storagePath);
});

afterEach(function () {
    app()->useStoragePath($this->originalStoragePath);
    (new Filesystem())->deleteDirectory($this->storagePath);
});

it('ends the seed on the target day, keeps budgets on the 1st and dumps it back at the anchor', function () {
    config(['demo.seed_anchor_date' => '2008-12-31']);
    $user = User::factory()->create(['id' => 1]);
    $transaction = Transaction::factory()->for($user)->withdrawal($user)->create(['date' => '2008-12-31']);
    $budget = Budget::factory()->create([
        'user_id' => $user->id,
        'category_id' => Category::factory()->create(['user_id' => $user->id])->id,
        'frequency' => 'MONTHLY',
        'start_date' => '2008-01-01',
        'end_date' => null,
    ]);
    $exporter = app(SandboxDemoDataExporter::class);

    $exporter->shiftAnchorTo(Carbon::parse('2026-12-23'));

    expect(Transaction::findOrFail($transaction->id)->date->toDateString())->toBe('2026-12-23')
        ->and(Budget::findOrFail($budget->id)->start_date->toDateString())->toBe('2026-01-01')
        ->and($exporter->shiftedTo()->toDateString())->toBe('2026-12-23');

    $path = storage_path('app/demo_shift_test.sql');
    $exporter->export($path);
    $dump = file_get_contents($path);

    expect($dump)->toContain("'2008-12-31'")
        // The export never commits the shift back
        ->and(Transaction::findOrFail($transaction->id)->date->toDateString())->toBe('2026-12-23');
});

it('refuses to export without knowing the shift of the last reset', function () {
    expect(storage_path('app/demo_seed_shifted_to.txt'))->toStartWith($this->storagePath)->not->toBeFile();

    app(SandboxDemoDataExporter::class)->export(storage_path('app/demo_shift_test.sql'));
})->throws(RuntimeException::class, 'app:sandbox:reset-database');

it('leaves the values the reset fills in out of the dump', function () {
    $user = User::factory()->create(['id' => 1]);
    Investment::factory()->for($user)->create(['last_price_fetch_error_message' => 'Missing required provider credentials']);

    $path = storage_path('app/demo_shift_test.sql');
    app(SandboxDemoDataExporter::class)->dumpTo($path);
    $dump = file_get_contents($path);

    expect($dump)->not->toContain('Missing required provider credentials')
        ->and($dump)->not->toContain('last_price_fetch_error_message');
});

it('keeps the next date of a monthly schedule on its rule, and restores it when shifting back', function () {
    $user = User::factory()->create(['id' => 1]);
    $transaction = Transaction::factory()->for($user)->withdrawal_schedule($user)->create();
    $transaction->transactionSchedule->update([
        'start_date' => '2007-07-15',
        'next_date' => '2008-11-15',
        'frequency' => 'MONTHLY',
        'interval' => 1,
        'end_date' => null,
        'count' => null,
    ]);
    $exporter = app(SandboxDemoDataExporter::class);

    // The same number of days moves the 15th of July to the 6th, but the 15th of November to the 7th
    $exporter->shiftDates(Carbon::parse('2008-12-31'), Carbon::parse('2026-12-23'));

    $schedule = TransactionSchedule::findOrFail($transaction->transactionSchedule->id);
    expect($schedule->start_date->toDateString())->toBe('2025-07-06')
        ->and($schedule->next_date->toDateString())->toBe('2026-11-06');

    $exporter->shiftDates(Carbon::parse('2026-12-23'), Carbon::parse('2008-12-31'));

    expect(TransactionSchedule::findOrFail($transaction->transactionSchedule->id)->next_date->toDateString())->toBe('2008-11-15');
});
