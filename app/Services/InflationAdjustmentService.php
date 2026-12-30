<?php

namespace App\Services;

use App\Casts\DecimalCast;
use App\Models\InflationRate;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Turns the user's recorded yearly inflation rates into factors that convert past base-currency
 * amounts to the prices of the year after the latest recorded year (usually the current year). The
 * factors are display-only estimates.
 *
 * Charts apply the factors in the browser: resources/js/shared/lib/inflation/index.js must follow
 * the same rules as factorForYear().
 */
class InflationAdjustmentService
{
    public function __construct(private readonly InflationCalculator $inflationCalculator)
    {
    }

    /**
     * Factors by year, from the earliest recorded year to the year after the latest one (the
     * reference year, with a factor of 1). A year without a rate counts as 0% and, if it is between
     * recorded years, is listed in missing_years.
     *
     * @return array{reference_year: int, factors: array<int, float>, missing_years: list<int>}|null
     *     null if the user has no rates
     */
    public function forUser(User $user): ?array
    {
        $inflationRates = $user->inflationRates()->get();

        if ($inflationRates->isEmpty()) {
            return null;
        }

        $rates = $inflationRates
            ->mapWithKeys(fn (InflationRate $rate) => [$rate->year => DecimalCast::toFloat($rate->rate)]);
        $referenceYear = (int) $rates->keys()->max() + 1;
        $earliestYear = (int) $rates->keys()->min();

        $factor = 1.0;
        $factors = [$referenceYear => $factor];
        $missingYears = [];

        // The rate of a year is the price change during it, so it converts the amounts of that year
        // (and of the earlier ones) to the prices of the next year
        for ($year = $referenceYear - 1; $year >= $earliestYear; $year--) {
            if (!$rates->has($year)) {
                $missingYears[] = $year;
            }

            $factor = $this->inflationCalculator->applyAnnualRate(
                $factor,
                $rates->get($year),
                Carbon::create($year),
                Carbon::create($year + 1),
            );
            $factors[$year] = $factor;
        }

        return [
            'reference_year' => $referenceYear,
            'factors' => $factors,
            'missing_years' => array_reverse($missingYears),
        ];
    }

    /**
     * @param array{reference_year: int, factors: array<int, float>, missing_years: list<int>}|null $adjustment
     *     Result of forUser()
     */
    public function factorForYear(?array $adjustment, int $year): float
    {
        if ($adjustment === null || $year >= $adjustment['reference_year']) {
            return 1.0;
        }

        // Years before the first factor have no rates, which count as 0%
        return $adjustment['factors'][$year] ?? $adjustment['factors'][min(array_keys($adjustment['factors']))];
    }
}
