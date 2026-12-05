<?php

namespace Database\Factories;

use App\Models\InflationRate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\InflationRate>
 */
class InflationRateFactory extends Factory
{
    /** Years given out per user, as a batch is made before any of it is saved */
    private array $pickedYears = [];

    // Each batch reserves its own years, also when the same factory instance is reused
    public function make($attributes = [], ?Model $parent = null)
    {
        $this->pickedYears = [];

        return parent::make($attributes, $parent);
    }

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            // Deferred, so an explicit year skips it; unique per user, as in the database
            'year' => function (array $attributes) {
                $userId = $attributes['user_id'];
                $year = fake()->randomElement(array_diff(
                    range(1950, now()->year),
                    InflationRate::where('user_id', $userId)->pluck('year')->all(),
                    $this->pickedYears[$userId] ?? [],
                ));
                $this->pickedYears[$userId][] = $year;

                return $year;
            },
            'rate' => fake()->randomFloat(2, -1, 20),
        ];
    }
}
