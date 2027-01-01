<?php

use App\Models\AiDocument;
use App\Models\AiProviderConfig;
use App\Models\User;
use App\Services\AiStepGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

const STORED_KEY = 'sk-stored-1234567890';
const COMPATIBLE_URL = 'https://93.184.216.34/v1';
const OTHER_URL = 'https://93.184.216.35/v1';

function openAiPayload(array $overrides = []): array
{
    return $overrides + ['provider' => 'openai', 'model' => 'gpt-5.6-luna', 'api_key' => 'sk-new-1234567890'];
}

function compatiblePayload(array $overrides = []): array
{
    return $overrides + ['provider' => 'openai_compatible', 'model' => 'my-model', 'base_url' => COMPATIBLE_URL];
}

function fakeProviderAnswer(): void
{
    Http::fake(['*' => Http::response([
        'id' => 'resp_1',
        'model' => 'test',
        'status' => 'completed',
        'output' => [['type' => 'message', 'status' => 'completed', 'content' => [['type' => 'output_text', 'text' => 'OK', 'annotations' => []]]]],
        'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
    ])]);
}

beforeEach(function () {
    config(['yaffa.ai_allow_private_endpoints' => false]);
    Http::preventStrayRequests();
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user, ['settings']);
    $this->makeProvider = fn (array $attributes = []) => AiProviderConfig::factory()->for($this->user)->create($attributes + ['api_key' => STORED_KEY]);
    $this->makeCompatible = fn (array $attributes = []) => AiProviderConfig::factory()->for($this->user)->openAiCompatible(COMPATIBLE_URL)
        ->create($attributes + ['api_key' => STORED_KEY]);
});

it('creates identical providers, the first one being the default', function () {
    $this->getJson(route('api.v1.ai.providers.index'))->assertOk()->assertExactJson([]);

    foreach ([true, false] as $isDefault) {
        $this->postJson(route('api.v1.ai.providers.store'), openAiPayload(['name' => 'Same']))
            ->assertCreated()
            ->assertJsonPath('is_default', $isDefault);
    }
    AiProviderConfig::factory()->create();

    $this->getJson(route('api.v1.ai.providers.index'))
        ->assertOk()
        ->assertJsonCount(2)
        ->assertDontSee('sk-new-1234567890')
        ->assertJsonPath('0.name', 'Same')
        ->assertJsonPath('0.has_api_key', true)
        ->assertJsonPath('0.tasks', [])
        ->assertJsonMissingPath('0.api_key');
});

it('reports whether a provider can read images', function (string $model, bool $enabled, bool $expected) {
    ($this->makeProvider)(['model' => $model, 'vision_enabled' => $enabled]);

    $this->getJson(route('api.v1.ai.providers.index'))->assertJsonPath('0.can_read_images', $expected);
})->with([
    'enabled' => ['gpt-5.6-luna', true, true],
    'switched off by the user' => ['gpt-5.6-luna', false, false],
    'removed model' => ['gone', true, false],
]);

it('moves the default with a partial update and refuses to unset it', function () {
    $first = ($this->makeProvider)();
    $second = ($this->makeCompatible)();
    $foreign = AiProviderConfig::factory()->create();

    $this->patchJson(route('api.v1.ai.providers.update', $first), ['is_default' => false])->assertJsonValidationErrors('is_default');
    $this->patchJson(route('api.v1.ai.providers.update', $foreign), ['is_default' => true])->assertForbidden();
    $this->patchJson(route('api.v1.ai.providers.update', $second), ['is_default' => true])->assertOk()->assertJsonPath('is_default', true);

    expect($first->fresh()->is_default)->toBeFalse()
        ->and($second->fresh()->only('is_default', 'model', 'base_url', 'api_key'))
        ->toBe(['is_default' => true, 'model' => 'my-model', 'base_url' => COMPATIBLE_URL, 'api_key' => STORED_KEY])
        ->and($foreign->fresh()->is_default)->toBeTrue();
});

it('locks the user before changing a provider, like every other change', function () {
    ($this->makeProvider)();
    $second = ($this->makeProvider)();
    DB::enableQueryLog();

    $this->patchJson(route('api.v1.ai.providers.update', $second), ['name' => 'Renamed', 'is_default' => true])->assertOk();

    $queries = collect(DB::getQueryLog())->pluck('query');
    $lock = $queries->search(fn (string $query) => str_contains($query, '`users`') && str_ends_with($query, 'for update'));
    $update = $queries->search(fn (string $query) => str_starts_with($query, 'update `ai_provider_configs`'));
    expect($lock)->toBeInt()->and($update)->toBeInt()->toBeGreaterThan($lock);
});

it('never mixes connection values when two updates overlap', function (array $stored, array $overlapping, array $payload, bool $accepted) {
    $config = ($this->makeCompatible)(['name' => 'Old', ...$stored]);
    $overlapping = array_intersect_key(AiProviderConfig::factory()->make($overlapping)->getAttributes(), $overlapping);

    // The other update finishes while this one, which has already loaded the provider, waits for the lock
    $done = false;
    DB::listen(function ($query) use (&$done, $config, $overlapping) {
        if (! $done && str_contains($query->sql, '`users`') && str_ends_with($query->sql, 'for update')) {
            $done = true;
            DB::table('ai_provider_configs')->where('id', $config->id)->update($overlapping);
        }
    });

    $response = $this->patchJson(route('api.v1.ai.providers.update', $config), $payload);

    expect($done)->toBeTrue();
    $accepted
        ? $response->assertOk()->assertJsonPath('base_url', $overlapping['base_url'])->assertJsonPath('name', 'Renamed')
        : $response->assertConflict()->assertJsonPath('error.code', 'PROVIDER_CHANGED');

    // The other update is kept in full
    $row = (array) DB::table('ai_provider_configs')->find($config->id);
    expect(array_intersect_key($row, $overlapping))->toEqualCanonicalizing($overlapping)
        ->and($row['name'])->toBe($accepted ? 'Renamed' : 'Old');
})->with([
    'key added for the old URL' => [['api_key' => null], ['base_url' => COMPATIBLE_URL, 'api_key' => STORED_KEY], ['base_url' => OTHER_URL], false],
    'URL changed under a new key' => [[], ['base_url' => OTHER_URL, 'api_key' => null], ['base_url' => COMPATIBLE_URL, 'api_key' => 'sk-new-1234567890'], false],
    'provider changed under a new model' => [['api_key' => null], ['provider' => 'openai', 'model' => 'gpt-5.6-luna', 'base_url' => null, 'api_key' => STORED_KEY], ['model' => 'other-model'], false],
    'URL and key changed under a new name' => [['api_key' => null], ['base_url' => OTHER_URL, 'api_key' => STORED_KEY], ['name' => 'Renamed'], true],
    'URL and key changed under a new name, all fields sent' => [['api_key' => null], ['base_url' => OTHER_URL, 'api_key' => STORED_KEY], compatiblePayload(['name' => 'Renamed', 'api_key' => '']), true],
]);

it('deletes the default provider only when it is the last one', function () {
    $default = ($this->makeProvider)();
    $other = ($this->makeProvider)();

    $this->deleteJson(route('api.v1.ai.providers.destroy', $default))->assertConflict()->assertJsonPath('error.code', 'DEFAULT_PROVIDER_IN_USE');
    $this->deleteJson(route('api.v1.ai.providers.destroy', $other))->assertNoContent();
    $this->deleteJson(route('api.v1.ai.providers.destroy', $default))->assertNoContent();

    expect($this->user->aiProviderConfigs()->count())->toBe(0);
});

it('requires an API key except for OpenAI-compatible servers', function () {
    foreach ([null, '', '__existing__'] as $key) {
        $this->postJson(route('api.v1.ai.providers.store'), openAiPayload(['api_key' => $key]))->assertJsonValidationErrors('api_key');
    }

    $this->postJson(route('api.v1.ai.providers.store'), compatiblePayload())->assertCreated()->assertJsonPath('has_api_key', false);
    $this->postJson(route('api.v1.ai.providers.store'), compatiblePayload(['api_key' => 'short']))->assertCreated()->assertJsonPath('has_api_key', true);
});

it('never keeps the stored key for another provider or URL', function (string $route) {
    $hosted = ($this->makeProvider)();
    $compatible = ($this->makeCompatible)();

    // Hosted providers need a key, so a new one is required
    foreach ([null, '__existing__'] as $key) {
        $this->patchJson(route($route, $hosted), ['provider' => 'gemini', 'model' => 'gemini-3.6-flash', 'api_key' => $key])
            ->assertJsonValidationErrors('api_key');
    }
    expect($hosted->fresh()->provider)->toBe('openai');

    // OpenAI-compatible servers can do without, so the old one is dropped
    $this->patchJson(route($route, $hosted), compatiblePayload())->assertOk()->assertJsonPath('has_api_key', false);
    $this->patchJson(route($route, $compatible), compatiblePayload(['base_url' => OTHER_URL]))->assertOk()->assertJsonPath('has_api_key', false);

    expect($hosted->fresh()->api_key)->toBeNull()->and($compatible->fresh()->api_key)->toBeNull();
})->with(['api.v1.ai.providers.update', 'api.v1.ai.config.update']);

it('removes a stored key only from OpenAI-compatible servers', function () {
    $hosted = ($this->makeProvider)();
    $compatible = ($this->makeCompatible)();

    $this->patchJson(route('api.v1.ai.providers.update', $compatible), ['name' => 'Renamed', 'api_key' => ''])->assertJsonPath('has_api_key', true);
    $this->patchJson(route('api.v1.ai.providers.update', $compatible), ['remove_api_key' => true])->assertOk()->assertJsonPath('has_api_key', false);
    $this->patchJson(route('api.v1.ai.providers.update', $hosted), ['remove_api_key' => true])->assertJsonValidationErrors('remove_api_key');

    expect($hosted->fresh()->api_key)->toBe(STORED_KEY);
});

it('replaces or removes a key that can no longer be decrypted', function () {
    $config = ($this->makeCompatible)();
    DB::table('ai_provider_configs')->where('id', $config->id)->update(['api_key' => 'encrypted-with-another-app-key']);

    $this->getJson(route('api.v1.ai.providers.index'))->assertOk()->assertJsonPath('0.has_api_key', true);
    $this->patchJson(route('api.v1.ai.providers.update', $config), ['name' => 'Renamed'])->assertOk();
    $this->patchJson(route('api.v1.ai.providers.update', $config), ['api_key' => 'sk-new-1234567890'])->assertOk();
    expect($config->fresh()->api_key)->toBe('sk-new-1234567890');

    DB::table('ai_provider_configs')->where('id', $config->id)->update(['api_key' => 'encrypted-with-another-app-key']);
    $this->patchJson(route('api.v1.ai.providers.update', $config), ['remove_api_key' => true])->assertOk();
    expect($config->fresh()->api_key)->toBeNull();
});

it('tests a saved provider with its own stored key', function () {
    fakeProviderAnswer();
    ($this->makeProvider)(['api_key' => 'sk-of-the-default-1234']);
    $other = ($this->makeProvider)();
    $foreign = AiProviderConfig::factory()->create();

    $this->postJson(route('api.v1.ai.providers.test'), openAiPayload(['api_key' => null, 'config_id' => $other->id]))->assertOk();
    $this->postJson(route('api.v1.ai.providers.test'), openAiPayload(['api_key' => null, 'config_id' => $foreign->id]))->assertJsonValidationErrors(['config_id', 'api_key']);
    $this->postJson(route('api.v1.ai.providers.test'), openAiPayload(['api_key' => null]))->assertJsonValidationErrors('api_key');

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer ' . STORED_KEY));
});

it('never sends the stored key to another URL when testing the connection', function (string $route) {
    fakeProviderAnswer();
    $config = ($this->makeCompatible)();
    $payload = ['api_key' => '__existing__'] + ($route === 'api.v1.ai.providers.test' ? ['config_id' => $config->id] : []);

    $this->postJson(route($route), compatiblePayload($payload))->assertOk();
    $this->postJson(route($route), compatiblePayload(['base_url' => OTHER_URL] + $payload))->assertOk();
    $this->postJson(route($route), openAiPayload($payload))->assertJsonValidationErrors('api_key');

    expect(Http::recorded()->map(fn (array $pair) => [$pair[0]->url(), $pair[0]->header('Authorization')])->all())->toBe([
        [COMPATIBLE_URL . '/responses', ['Bearer ' . STORED_KEY]],
        [OTHER_URL . '/responses', []],
    ]);
})->with(['api.v1.ai.providers.test', 'api.v1.ai.config.test']);

it("sends none of the operator's OpenAI credentials to a server without a key", function () {
    fakeProviderAnswer();
    config(['prism.providers.openai.api_key' => 'sk-operator', 'prism.providers.openai.organization' => 'org', 'prism.providers.openai.project' => 'proj']);
    $config = ($this->makeCompatible)(['api_key' => null]);

    app(AiStepGateway::class)->matchPayeeId($config, AiDocument::factory()->for($this->user)->create(), 'Prompt');
    $this->postJson(route('api.v1.ai.providers.test'), compatiblePayload())->assertOk();

    Http::assertSentCount(2);
    Http::assertNotSent(fn (Request $request) => $request->hasHeader('Authorization') || $request->hasHeader('OpenAI-Organization') || $request->hasHeader('OpenAI-Project'));
});

it('keeps the deprecated routes working on the default provider', function () {
    ($this->makeProvider)();
    $second = ($this->makeProvider)(['model' => 'gpt-5.6-terra']);
    $second->makeDefault();

    $this->getJson(route('api.v1.ai.config.show'))->assertOk()->assertJsonPath('id', $second->id);
    $this->postJson(route('api.v1.ai.config.store'), openAiPayload())->assertJsonValidationErrors('provider');
    $this->patchJson(route('api.v1.ai.config.update', $second), ['is_default' => false])->assertJsonValidationErrors(['provider', 'model']);
});

it('marks existing providers as default and survives a rollback with a missing key', function () {
    $migration = require database_path('migrations/2026_12_29_000001_support_multiple_ai_provider_configs.php');
    $first = ($this->makeProvider)();
    $second = ($this->makeCompatible)(['api_key' => null]);
    $second->makeDefault();
    $other = AiProviderConfig::factory()->create();
    $keyBefore = $first->getRawOriginal('api_key');

    // Schema changes commit the test's transaction, so clean up by hand
    try {
        $migration->down();
        $hadDefaultColumn = Schema::hasColumn('ai_provider_configs', 'is_default');
        $missingKey = $second->fresh()->api_key;
        $migration->up();

        expect($hadDefaultColumn)->toBeFalse()
            ->and($missingKey)->toBe('')
            ->and($first->fresh()->is_default)->toBeTrue()
            ->and($first->fresh()->getRawOriginal('api_key'))->toBe($keyBefore)
            ->and($second->fresh()->is_default)->toBeFalse()
            ->and($other->fresh()->is_default)->toBeTrue();
    } finally {
        User::query()->whereKey([$this->user->id, $other->user_id])->delete();
    }
});

it('only allows reading the providers in sandbox mode', function () {
    $default = ($this->makeProvider)();
    $other = ($this->makeProvider)()->fresh();
    config(['yaffa.sandbox_mode' => true]);
    Http::fake();

    foreach (['api.v1.ai.providers', 'api.v1.ai.config'] as $routes) {
        foreach ([
            $this->postJson(route("{$routes}.store"), openAiPayload()),
            $this->patchJson(route("{$routes}.update", $other), openAiPayload(['is_default' => true])),
            $this->deleteJson(route("{$routes}.destroy", $other)),
            $this->postJson(route("{$routes}.test"), openAiPayload()),
            // Refused before the validation, which would look up the host
            $this->postJson(route("{$routes}.test"), []),
        ] as $response) {
            $response->assertForbidden()->assertJsonPath('error.message', __('This action is not allowed in sandbox mode.'));
        }
    }

    Http::assertNothingSent();
    $this->getJson(route('api.v1.ai.config.show'))->assertOk()->assertJsonPath('id', $default->id);
    $this->getJson(route('api.v1.ai.providers.index'))->assertOk()->assertJsonCount(2);
    expect($other->fresh()->getAttributes())->toBe($other->getAttributes());
});
