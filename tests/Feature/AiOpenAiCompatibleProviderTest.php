<?php

use App\Exceptions\UnsafeEndpointUrlException;
use App\Models\AiProviderConfig;
use App\Models\User;
use App\Services\PublicEndpointUrlValidator;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['yaffa.ai_allow_private_endpoints' => false]); // independent of the local .env
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user, ['read', 'write', 'settings']);
});

function compatPayload(array $overrides = []): array
{
    return array_merge([
        'provider' => 'openai_compatible',
        'model' => 'my-custom-model',
        'api_key' => 'sk-test-1234567890',
        'base_url' => 'https://93.184.216.34/v1',
    ], $overrides);
}

it('stores an openai-compatible config with a free-text model and base url', function () {
    $this->postJson(route('api.v1.ai.config.store'), compatPayload())
        ->assertCreated()
        ->assertJsonPath('base_url', 'https://93.184.216.34/v1');

    $config = AiProviderConfig::first();
    expect($config->isModelAvailable())->toBeTrue()
        ->and($config->prismProvider())->toBe('openai')
        ->and($config->prismConfig()['url'])->toBe('https://93.184.216.34/v1');
});

it('requires a base url for openai-compatible', function () {
    $this->postJson(route('api.v1.ai.config.store'), compatPayload(['base_url' => null]))
        ->assertJsonValidationErrors('base_url');
});

it('rejects base url for regular providers', function () {
    $this->postJson(route('api.v1.ai.config.store'), [
        'provider' => 'openai',
        'model' => 'gpt-5.6-luna',
        'api_key' => 'sk-test-1234567890',
        'base_url' => 'https://example.com',
    ])->assertJsonValidationErrors('base_url');
});

it('blocks private hosts unless the operator opts in, and metadata always', function () {
    $this->postJson(route('api.v1.ai.config.store'), compatPayload(['base_url' => 'http://192.168.1.10:11434/v1']))
        ->assertJsonValidationErrors('base_url');

    config(['yaffa.ai_allow_private_endpoints' => true]);

    $this->postJson(route('api.v1.ai.config.store'), compatPayload(['base_url' => 'http://169.254.169.254/v1']))
        ->assertJsonValidationErrors('base_url');
    $this->postJson(route('api.v1.ai.config.store'), compatPayload(['base_url' => 'http://192.168.1.10:11434/v1']))
        ->assertCreated();
});

it('pins custom endpoints to the validated addresses and refuses unresolvable hosts', function () {
    expect(AiProviderConfig::buildPrismClientOptions('openai_compatible', 'https://93.184.216.34/v1'))
        ->toBe(['allow_redirects' => false]);

    config(['yaffa.ai_allow_private_endpoints' => true]);

    expect(AiProviderConfig::buildPrismClientOptions('openai_compatible', 'http://localhost:11434/v1')['curl'][CURLOPT_RESOLVE][0])
        ->toStartWith('localhost:11434:');

    expect(fn () => AiProviderConfig::buildPrismClientOptions('openai_compatible', 'https://nope.invalid/v1'))
        ->toThrow(UnsafeEndpointUrlException::class);
});

it('blocks link-local and mapped metadata addresses whose bytes look like UTF-8', function (string $ip) {
    expect(fn () => PublicEndpointUrlValidator::assertPublic("http://[{$ip}]/", true))
        ->toThrow(UnsafeEndpointUrlException::class);
})->with(['fe80::c3a9', 'febf::c3a9:c3a9', '::ffff:169.254.195.169']);

it('reports malformed and unresolvable base urls as field errors when testing the connection', function (string $url) {
    $this->postJson(route('api.v1.ai.config.test'), compatPayload(['base_url' => $url]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('base_url');
})->with(['not-a-url', 'ftp://example.com/v1', 'https://nope.invalid/v1']);
