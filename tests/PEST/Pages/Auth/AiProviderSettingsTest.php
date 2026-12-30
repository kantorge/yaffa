<?php

use App\Models\AiProviderConfig;
use App\Models\User;
use Illuminate\Support\Facades\Http;

const AI_SETTINGS_URL = '/user/ai-settings';

beforeEach(function () {
    // The settings are not available in sandbox mode
    config(['yaffa.sandbox_mode' => false]);
    // The connection test must not call the real provider
    Http::fake(['*' => Http::response(['error' => ['message' => 'Incorrect API key provided', 'type' => 'invalid_request_error']], 401)]);

    $this->user = User::factory()->create(['language' => 'en', 'email_verified_at' => now()]);
    $this->actingAs($this->user);
});

function aiSettingsReady(object $page): void
{
    test()->waitUntil($page, "document.querySelector('#aiProviderConfigForm')");
    test()->waitForTextIn($page, 'body', 'AI provider configuration');
}

function aiSettingsOpenForm(object $page): void
{
    test()->waitUntil($page, "document.querySelector('[dusk=\"button-add-ai-provider\"]')");
    $page->click('[dusk="button-add-ai-provider"]');
    test()->waitUntil($page, "document.querySelector('#provider')");
}

function aiSettingsChoose(object $page, string $provider, string $model): void
{
    $page->select('#provider', $provider);
    test()->waitUntil($page, "document.querySelector('#model option[value=\"{$model}\"]')");
    $page->select('#model', $model);
}

it('offers the configured providers and their models', function () {
    $providers = config('ai-documents.providers');

    $page = visit(AI_SETTINGS_URL);
    aiSettingsReady($page);
    $page->assertSee('No AI provider configured yet.')
        ->assertSeeIn('[dusk="button-add-ai-provider"]', 'Add AI provider');
    aiSettingsOpenForm($page);

    $page->assertVisible('#provider')
        ->assertMissing('#model');
    foreach ($providers as $provider) {
        $this->waitForTextIn($page, '#provider', $provider['name']);
    }

    $models = reset($providers)['models'];
    $page->select('#provider', array_key_first($providers));
    $this->waitForTextIn($page, '#model', 'Select model…');
    foreach (array_is_list($models) ? $models : array_keys($models) as $model) {
        $this->waitForTextIn($page, '#model', $model);
    }

    $page->assertVisible('#api_key')
        ->assertValue('#api_key', '');

    // Deprecated models are listed, but cannot be selected
    $visionModel = array_is_list($models) ? null : array_find_key($models, fn (array $meta) => ! empty($meta['vision']) && ($meta['supported'] ?? true));
    if ($visionModel !== null) {
        $page->select('#model', $visionModel);
        $this->waitUntil($page, "document.querySelector('#vision_enabled')");
        $page->assertVisible('#vision_enabled');
    }

    $page->click('[dusk="button-cancel-add-ai-provider"]');
    $this->waitUntil($page, "!document.querySelector('#provider')");
    $page->assertSee('No AI provider configured yet.')
        ->assertNoJavaScriptErrors();
})->group('extended');

it('saves a new API key and does not show it', function () {
    $config = AiProviderConfig::factory()->create([
        'user_id' => $this->user->id,
        'provider' => 'openai',
        'model' => 'gpt-5.6-luna',
        'api_key' => 'sk-old-key-1234567890abcdefghij',
    ]);

    $page = visit(AI_SETTINGS_URL);
    aiSettingsReady($page);
    $this->waitUntil($page, "document.querySelector('#api_key')");
    $page->type('#api_key', 'sk-new-key-1234567890abcdefghij')
        ->click('[dusk="button-save-ai-config"]');

    $this->waitForTextIn($page, '.toast.bg-success', 'AI provider configuration updated');
    $this->waitUntil($page, "document.querySelector('#api_key').value === ''");
    $page->assertPresent('[dusk="api-key-hint"]')
        ->assertNoJavaScriptErrors();
    expect($config->fresh()->api_key)->toBe('sk-new-key-1234567890abcdefghij');
})->group('extended');

it('shows the error of a failed connection test', function () {
    $page = visit(AI_SETTINGS_URL);
    aiSettingsReady($page);
    aiSettingsOpenForm($page);
    aiSettingsChoose($page, 'openai', 'gpt-5.6-luna');
    $page->type('#api_key', 'sk-invalid-12345')
        ->click('[dusk="button-test-connection"]');

    $this->waitUntil($page, "document.querySelector('#aiProviderConfigForm .alert-danger')");
    Http::assertSentCount(1);
})->group('extended');

it('clears the AI provider form on cancel', function () {
    $page = visit(AI_SETTINGS_URL);
    aiSettingsReady($page);
    aiSettingsOpenForm($page);
    aiSettingsChoose($page, 'openai', 'gpt-5.6-luna');
    $page->type('#api_key', 'sk-test-1234567890abcdefghij')
        ->click('[dusk="button-cancel-add-ai-provider"]');
    $this->waitUntil($page, "!document.querySelector('#provider')");

    aiSettingsOpenForm($page);
    $page->assertValue('#provider', '');
    // The other fields are only shown once a provider is selected
    $page->select('#provider', 'openai');
    $this->waitUntil($page, "document.querySelector('#api_key')");
    $page->assertValue('#api_key', '')
        ->assertNoJavaScriptErrors();
})->group('extended');

it('creates, updates and deletes the AI provider configuration', function () {
    $page = visit(AI_SETTINGS_URL);
    aiSettingsReady($page);
    aiSettingsOpenForm($page);
    aiSettingsChoose($page, 'openai', 'gpt-5.6-luna');
    $page->type('#api_key', 'sk-test-1234567890abcdefghij')
        ->click('[dusk="button-save-ai-config"]');
    $this->waitForTextIn($page, '.toast-container', 'AI provider configuration created');
    // The form shows the saved configuration, except the API key
    $this->waitUntil($page, "document.querySelector('[dusk=\"api-key-hint\"]')");
    $page->assertValue('#provider', 'openai')
        ->assertValue('#model', 'gpt-5.6-luna')
        ->assertValue('#api_key', '');

    $page->select('#model', 'gpt-5.6-terra')
        ->click('[dusk="button-save-ai-config"]');
    $this->waitForTextIn($page, '.toast-container', 'AI provider configuration updated');
    expect(AiProviderConfig::where('user_id', $this->user->id)->sole()->model)->toBe('gpt-5.6-terra');

    $page->click('[dusk="button-delete-ai-config"]');
    $this->confirmSwal($page);
    $this->waitForTextIn($page, '.toast-container', 'AI provider configuration deleted');
    $this->assertDatabaseMissing('ai_provider_configs', ['user_id' => $this->user->id]);

    $page->refresh();
    $this->waitForTextIn($page, 'body', 'No AI provider configured yet.');
    $page->assertNoJavaScriptErrors();
})->group('extended');

it('reports an invalid API key as a validation error', function () {
    $page = visit(AI_SETTINGS_URL);
    aiSettingsReady($page);
    aiSettingsOpenForm($page);
    aiSettingsChoose($page, 'openai', 'gpt-5.6-luna');
    $page->type('#api_key', 'short')
        ->click('[dusk="button-save-ai-config"]');

    $this->waitForTextIn($page, '.toast.bg-danger', 'Validation failed. Please check the form for errors.');
    $this->assertDatabaseMissing('ai_provider_configs', ['user_id' => $this->user->id]);
})->group('extended');

it('removes the connection test result when the provider changes', function () {
    $page = visit(AI_SETTINGS_URL);
    aiSettingsReady($page);
    aiSettingsOpenForm($page);
    aiSettingsChoose($page, 'openai', 'gpt-5.6-luna');
    $page->type('#api_key', 'sk-test-1234567890abcdefghij')
        ->click('[dusk="button-test-connection"]');
    $this->waitUntil($page, "document.querySelector('#aiProviderConfigForm .alert')");

    $page->select('#provider', 'gemini');
    $this->waitUntil($page, "!document.querySelector('#aiProviderConfigForm .alert')");
})->group('extended');
