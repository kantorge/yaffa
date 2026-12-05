<?php

namespace Database\Factories;

use App\Models\InflationRate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\InflationRate>
 */
class InflationRateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            // Deferred, so an explicit year skips it; unique per user, as in the database
            'year' => fn (array $attributes) => fake()->randomElement(array_diff(
                range(1950, now()->year),
                InflationRate::where('user_id', $attributes['user_id'])->pluck('year')->all(),
            )),
            'rate' => fake()->randomFloat(2, -1, 20),
        ];
    }
}
