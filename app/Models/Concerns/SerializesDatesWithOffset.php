<?php

namespace App\Models\Concerns;

use Carbon\Carbon;
use DateTimeInterface;

/**
 * Serializes the model's dates in the app timezone, with its UTC offset, instead of converting them
 * to UTC (Laravel's default). Required by every model with a DATE column: a date-only value is
 * midnight in the app timezone, and converting it to UTC moves it to the previous day in every
 * timezone ahead of UTC, while the frontend only reads the date part.
 *
 * Uses the global JSON format set in AppServiceProvider, so the output is identical to Laravel's
 * default when the app timezone is UTC.
 */
trait SerializesDatesWithOffset
{
    protected function serializeDate(DateTimeInterface $date): string
    {
        return (string) Carbon::instance($date)->jsonSerialize();
    }
}
