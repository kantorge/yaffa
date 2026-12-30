<?php

namespace App\Console\Commands;

use App\Jobs\GetCurrencyRates as GetCurrencyRatesJob;
use App\Models\Currency;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('app:currency-rates:get {iso_codes?*} {--from= : Retrieve rates from this date (Y-m-d) instead of from the latest stored rate}')]
#[Description('Run retrieval of currency rates for all currencies against the base currency.')]
class GetCurrencyRates extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $from = null;
        $fromOption = $this->option('from');
        if ($fromOption !== null) {
            try {
                $from = Carbon::createFromFormat('!Y-m-d', (string) $fromOption);
            } catch (Throwable) {
                $from = null;
            }

            // A round trip refuses dates PHP would roll over (2021-02-30) and unpadded ones (2021-1-5)
            if (! $from || $from->format('Y-m-d') !== $fromOption) {
                $this->error('The --from option must be a date in Y-m-d format.');

                return Command::FAILURE;
            }

            // Currency::retrieveCurrencyRateToBase() retrieves up to yesterday, the API refuses a later start
            if ($from->isAfter(Carbon::yesterday())) {
                $this->error('The --from option must not be later than yesterday.');

                return Command::FAILURE;
            }
        }

        // Check if specific currencies are requested
        $requestedCurrencies = $this->argument('iso_codes');

        // Get all currencies of all users, which are not base currencies,
        // and has autotmatic currency rate retrieval enabled
        $currencies = Currency::notBase()->autoUpdate()
            // Optionally apply currency filter
            ->when($requestedCurrencies, function ($query, $requestedCurrencies) {
                $query->whereIn('iso_code', $requestedCurrencies);
            })
            ->get();

        // Loop all currencies and invoke the currency rate retrieval job
        $currencies->each(function ($currency) use ($from) {
            GetCurrencyRatesJob::dispatch($currency, $from);
        });

        return Command::SUCCESS;
    }
}
