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
     * Declared with a default rather than promoted, so a job queued before this property existed unserializes as null.
     */
    public ?Carbon $from = null;

    /**
     * Create a new job instance. Without $from, only the rates missing since the latest stored one are retrieved.
     */
    public function __construct(
        public Currency $currency,
        ?Carbon $from = null,
    ) {
        $this->from = $from;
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
