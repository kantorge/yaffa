<?php

use App\Models\InflationRate;
use App\Models\User;
use App\Services\InflationAdjustmentService;

function inflationAdjustmentFor(array $rates): ?array
{
    $user = User::factory()->create();
    foreach ($rates as $year => $rate) {
        InflationRate::factory()->for($user)->create(['year' => $year, 'rate' => $rate]);
    }

    return app(InflationAdjustmentService::class)->forUser($user);
}

it('returns nothing without own rates', function () {
    InflationRate::factory()->create(['year' => 2024, 'rate' => 10]);

    expect(inflationAdjustmentFor([]))->toBeNull()
        ->and(app(InflationAdjustmentService::class)->factorForYear(null, 2020))->toBe(1.0);
});

it('converts the amounts of the year of a single rate to the prices of the next year', function () {
    $adjustment = inflationAdjustmentFor([2024 => 10]);

    expect($adjustment['reference_year'])->toBe(2025)
        ->and(array_keys($adjustment['factors']))->toBe([2025, 2024])
        ->and($adjustment['factors'][2025])->toBe(1.0)
        ->and($adjustment['factors'][2024])->toEqualWithDelta(1.1, 1e-9)
        ->and($adjustment['missing_years'])->toBe([]);
});

it('compounds the rates of the later years, including deflation', function () {
    // Another user's rate of the same year must not be used
    InflationRate::factory()->create(['year' => 2024, 'rate' => 500]);

    $adjustment = inflationAdjustmentFor([2023 => -50, 2024 => 10, 2025 => 20]);

    expect($adjustment['reference_year'])->toBe(2026)
        ->and($adjustment['factors'][2026])->toBe(1.0)
        ->and($adjustment['factors'][2025])->toEqualWithDelta(1.2, 1e-9)
        ->and($adjustment['factors'][2024])->toEqualWithDelta(1.32, 1e-9)
        ->and($adjustment['factors'][2023])->toEqualWithDelta(0.66, 1e-9);
});

it('counts years without a rate as zero percent and lists them', function () {
    $adjustment = inflationAdjustmentFor([2020 => 10, 2023 => 20]);

    expect($adjustment['missing_years'])->toBe([2021, 2022])
        ->and($adjustment['factors'][2023])->toEqualWithDelta(1.2, 1e-9)
        ->and($adjustment['factors'][2022])->toEqualWithDelta(1.2, 1e-9)
        ->and($adjustment['factors'][2021])->toEqualWithDelta(1.2, 1e-9)
        ->and($adjustment['factors'][2020])->toEqualWithDelta(1.32, 1e-9);
});

it('leaves later years unchanged and uses the earliest factor for years before the rates', function () {
    $service = app(InflationAdjustmentService::class);
    $adjustment = inflationAdjustmentFor([2024 => 10, 2025 => 20]);

    expect($service->factorForYear($adjustment, 2027))->toBe(1.0)
        ->and($service->factorForYear($adjustment, 2026))->toBe(1.0)
        ->and($service->factorForYear($adjustment, 2025))->toEqualWithDelta(1.2, 1e-9)
        ->and($service->factorForYear($adjustment, 2024))->toEqualWithDelta(1.32, 1e-9)
        ->and($service->factorForYear($adjustment, 2010))->toEqualWithDelta(1.32, 1e-9);
});
