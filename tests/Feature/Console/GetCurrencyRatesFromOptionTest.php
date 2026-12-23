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

it('rejects a --from value that is not a Y-m-d date', function (string $from): void {
    $this->artisan('app:currency-rates:get', ['--from' => $from])->assertExitCode(1);

    Queue::assertNothingPushed();
})->with(['last year', '2021-02-30', '2021-1-5', '0', '']);

it('rejects a --from date later than yesterday, the end of the retrieval', function (): void {
    $this->artisan('app:currency-rates:get', ['--from' => now()->toDateString()])->assertExitCode(1);

    Queue::assertNothingPushed();
});

it('accepts yesterday as the --from date', function (): void {
    $this->artisan('app:currency-rates:get', ['--from' => now()->subDay()->toDateString()])->assertExitCode(0);

    Queue::assertPushed(GetCurrencyRatesJob::class);
});

it('treats a job queued before the from property existed as having no start date', function (): void {
    // Unserializing skips the constructor and the properties missing from the payload, like this does
    $job = (new ReflectionClass(GetCurrencyRatesJob::class))->newInstanceWithoutConstructor();

    expect($job->from)->toBeNull();
});
