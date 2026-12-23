<?php

namespace App\Jobs;

use App\Models\Currency;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GetCurrencyRates implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * Create a new job instance. Without $from, only the rates missing since the latest stored one are retrieved.
     */
    public function __construct(
        public Currency $currency,
        public ?Carbon $from = null,
    ) {
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        if ($this->from !== null) {
            $this->currency->retrieveCurrencyRateToBase($this->from);

            return;
        }

        $this->currency->retrieveMissingCurrencyRateToBase();
    }
}
