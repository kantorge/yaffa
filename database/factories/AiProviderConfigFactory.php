<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\AiProviderConfig>
 */
class AiProviderConfigFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'provider' => 'openai',
            'model' => 'gpt-5.6-luna',
            'api_key' => 'sk-' . fake()->sha256(),
            'vision_enabled' => false,
        ];
    }

    public function openAiCompatible(string $baseUrl = 'https://93.184.216.34/v1'): static
    {
        return $this->state([
            'provider' => 'openai_compatible',
            'model' => 'my-model',
            'base_url' => $baseUrl,
        ]);
    }
}
