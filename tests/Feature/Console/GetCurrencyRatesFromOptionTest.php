<?php

use App\Jobs\GetCurrencyRates as GetCurrencyRatesJob;
use App\Models\Currency;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->currency = Currency::factory()
        ->for(User::factory())
        ->create(['base' => null, 'auto_update' => true]);

    Queue::fake();
});

it('passes the --from date to the queued job', function (): void {
    $this->artisan('app:currency-rates:get', ['--from' => '2021-01-01'])->assertExitCode(0);

    Queue::assertPushed(
        GetCurrencyRatesJob::class,
        fn (GetCurrencyRatesJob $job): bool => $job->currency->is($this->currency)
            && $job->from?->toDateTimeString() === '2021-01-01 00:00:00'
    );
});

it('queues the job without a start date when --from is not given', function (): void {
    $this->artisan('app:currency-rates:get')->assertExitCode(0);

    Queue::assertPushed(GetCurrencyRatesJob::class, fn (GetCurrencyRatesJob $job): bool => $job->from === null);
});

it('rejects a --from value that is not a Y-m-d date', function (): void {
    $this->artisan('app:currency-rates:get', ['--from' => 'last year'])->assertExitCode(1);

    Queue::assertNothingPushed();
});
