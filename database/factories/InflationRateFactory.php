<?php

namespace Database\Factories;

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
            'year' => fake()->unique()->numberBetween(1950, now()->year),
            'rate' => fake()->randomFloat(2, -1, 20),
        ];
    }
}
