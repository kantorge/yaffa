<?php

use App\Enums\AiTask;
use App\Models\AiProviderConfig;
use App\Models\AiTaskAssignment;
use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    // Tesseract must not depend on the machine that runs the test
    config(['yaffa.sandbox_mode' => false, 'ai-documents.ocr.tesseract_enabled' => false]);

    // A user of its own: the demo user can have a provider from the environment
    $this->user = User::factory()->create(['language' => 'en', 'email_verified_at' => now()]);
    $this->actingAs($this->user);
});

it('adds providers, assigns one to a task, and falls back to the default when it is deleted', function () {
    $page = visit(route('user.ai-settings'));
    $this->waitForTextIn($page, '#aiProviderSettings', 'No AI provider configured yet.');
    $this->waitForTextIn($page, '#aiTaskSettings', 'Use "Add provider" first');

    // The first provider becomes the default
    $page->click('[dusk="button-add-ai-provider"]')
        ->fill('#aiProviderModal-name', 'Main provider')
        ->select('#aiProviderModal-provider', 'gemini')
        ->select('#aiProviderModal-model', 'gemini-3.5-flash-lite')
        ->fill('#aiProviderModal-api_key', 'first-key-1234567890')
        ->click('#aiProviderModal button[type="submit"]');
    $this->waitForTextIn($page, '#aiProviderSettings li', 'Main provider');
    $this->waitUntil($page, "!document.querySelector('.modal-backdrop')");

    // The second one is the same, except for its name and key
    $page->click('[dusk="button-add-ai-provider"]')
        ->fill('#aiProviderModal-name', 'Second provider')
        ->select('#aiProviderModal-provider', 'gemini')
        ->select('#aiProviderModal-model', 'gemini-3.5-flash-lite')
        ->fill('#aiProviderModal-api_key', 'second-key-1234567890')
        ->click('#aiProviderModal button[type="submit"]');
    $this->waitForTextIn($page, '#aiProviderSettings li:nth-child(2)', 'Second provider');
    $this->waitUntil($page, "!document.querySelector('.modal-backdrop')");

    $main = AiProviderConfig::where('user_id', $this->user->id)->where('name', 'Main provider')->sole();
    $second = AiProviderConfig::where('user_id', $this->user->id)->where('name', 'Second provider')->sole();
    expect($main->is_default)->toBeTrue()
        ->and($second->is_default)->toBeFalse();
    $page->assertDisabled('#aiProviderSettings li:nth-child(1) [dusk="button-delete-ai-provider"]');

    // Assign the second one; the provider list then names the task
    $page->select('#ai-task-category_matching', (string) $second->id)
        ->click('[dusk="button-save-ai-tasks"]');
    $this->waitForTextIn($page, '#aiProviderSettings li:nth-child(2)', 'Assigned tasks: Match categories');
    expect(AiTaskAssignment::where('user_id', $this->user->id)->sole())
        ->task->toBe(AiTask::CategoryMatching)
        ->ai_provider_config_id->toBe($second->id);

    // Deleting it warns about the task, which then uses the default again
    $page->click('#aiProviderSettings li:nth-child(2) [dusk="button-delete-ai-provider"]');
    $this->waitForTextIn($page, '.swal2-container', 'Match categories will use the default provider, Main provider.');
    $this->confirmSwal($page);
    $this->waitUntil($page, "document.querySelectorAll('#aiProviderSettings li').length === 1");
    $this->waitForTextIn($page, '#ai-task-category_matching option:checked', 'Default (Main provider)');

    expect($second->fresh())->toBeNull()
        ->and(AiTaskAssignment::where('user_id', $this->user->id)->exists())->toBeFalse();
})->group('critical');

it('edits a provider without touching its stored key', function () {
    $config = AiProviderConfig::factory()->for($this->user)->create([
        'name' => 'Old name',
        'provider' => 'openai',
        'model' => 'gpt-5.6-luna',
        'api_key' => 'stored-key-1234567890',
    ]);

    $page = visit(route('user.ai-settings'));
    $this->waitForTextIn($page, '#aiProviderSettings li', 'Old name');

    $page->click('[dusk="button-edit-ai-provider"]')
        ->assertValue('#aiProviderModal-api_key', '')
        ->fill('#aiProviderModal-name', 'New name')
        ->select('#aiProviderModal-model', 'gpt-5.6-terra')
        ->click('#aiProviderModal button[type="submit"]');
    $this->waitForTextIn($page, '#aiProviderSettings li', 'New name');

    expect($config->fresh())
        ->name->toBe('New name')
        ->model->toBe('gpt-5.6-terra')
        ->api_key->toBe('stored-key-1234567890');
})->group('critical');

it('shows a failed connection test and a rejected key in the form', function () {
    Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Incorrect API key provided']], 401)]);

    $page = visit(route('user.ai-settings'));
    $this->waitForTextIn($page, '#aiProviderSettings', 'No AI provider configured yet.');

    $page->click('[dusk="button-add-ai-provider"]')
        ->select('#aiProviderModal-provider', 'openai')
        ->select('#aiProviderModal-model', 'gpt-5.6-luna')
        ->fill('#aiProviderModal-api_key', 'invalid-key-1234567890')
        ->click('[dusk="button-test-connection"]');
    $this->waitForTextIn($page, '#aiProviderModal .alert-danger', 'Incorrect API key provided');

    // The result belongs to the tested values, so changing one removes it
    $page->fill('#aiProviderModal-api_key', 'short');
    $this->waitUntil($page, "!document.querySelector('#aiProviderModal .alert-danger')");

    $page->click('#aiProviderModal button[type="submit"]');
    $this->waitUntil($page, "document.querySelector('#aiProviderModal-api_key ~ .invalid-feedback, #aiProviderModal-api_key ~ .help-block')?.textContent.trim()");

    expect(AiProviderConfig::where('user_id', $this->user->id)->exists())->toBeFalse();
})->group('extended');

it('blocks edits while saving, and reports a save that failed without validation errors', function () {
    AiProviderConfig::factory()->for($this->user)->create(['name' => 'Old name', 'provider' => 'openai', 'model' => 'gpt-5.6-luna']);

    $page = visit(route('user.ai-settings'));
    $this->waitForTextIn($page, '#aiProviderSettings li', 'Old name');

    // Hold the save back until the test lets it fail, without a response
    $page->script("() => { window.axios.interceptors.request.use((config) => config.method === 'patch'
        ? new Promise((resolve, reject) => { window.failSave = () => reject(new Error('Network Error')); })
        : config); }");

    $page->click('[dusk="button-edit-ai-provider"]')
        ->fill('#aiProviderModal-name', 'New name')
        ->click('#aiProviderModal button[type="submit"]');
    $this->waitUntil($page, "window.failSave && document.querySelector('#aiProviderModal-name').matches(':disabled')");

    $page->script('() => window.failSave()');
    $this->waitForTextIn($page, 'body', 'An error occurred. Please try again later.');
    $this->waitUntil($page, "document.querySelector('#aiProviderModal-name').matches(':enabled')");
    $page->assertValue('#aiProviderModal-name', 'New name');
})->group('extended');

it('shows the loading state when loading the providers is retried', function () {
    AiProviderConfig::factory()->for($this->user)->create(['name' => 'Old name', 'provider' => 'openai', 'model' => 'gpt-5.6-luna']);

    $page = visit(route('user.ai-settings'));
    $this->waitForTextIn($page, '#aiProviderSettings li', 'Old name');

    // Fail the reload that follows a save, then never answer the retry
    $page->script("() => { window.failLoad = true;
        window.axios.interceptors.request.use((config) => config.method !== 'get' ? config : (window.failLoad
            ? Promise.reject(new Error('Network Error'))
            : new Promise(() => {}))); }");
    $page->click('[dusk="button-edit-ai-provider"]')
        ->fill('#aiProviderModal-name', 'New name')
        ->click('#aiProviderModal button[type="submit"]');
    $this->waitForTextIn($page, '#aiProviderSettings', 'Could not load the AI providers.');
    $this->waitUntil($page, "!document.querySelector('.modal-backdrop')");

    $page->script('() => { window.failLoad = false; }');
    $page->click('#aiProviderSettings .alert-danger button');
    $this->waitForTextIn($page, '#aiProviderSettings', 'Loading settings…');
    $this->waitForTextIn($page, '#aiTaskSettings', 'Loading settings…');
})->group('extended');
