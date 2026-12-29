<?php

use App\Exceptions\AiProviderFailureException;
use App\Models\AiDocument;
use App\Models\AiProviderConfig;
use App\Models\User;
use App\Services\AiStepGateway;
use App\Services\Import\AiImportProfileSuggestionService;
use App\Services\OcrService;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

// Fakes HTTP instead of Prism, so that Prism's own request building and finish reason mapping are covered.

function openAiAnswer(string $text): array
{
    return [
        'id' => 'resp_1',
        'model' => 'test',
        'status' => 'completed',
        'output' => [[
            'type' => 'message',
            'status' => 'completed',
            'content' => [['type' => 'output_text', 'text' => $text, 'annotations' => []]],
        ]],
        'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
    ];
}

function unusableAnswer(string $case): array
{
    $openAi = openAiAnswer('Leftover text');

    return match ($case) {
        'openai refusal' => array_replace_recursive($openAi, [
            'output' => [['content' => [['type' => 'refusal', 'refusal' => 'I cannot help with that.']]]],
        ]),
        'openai content filter' => ['status' => 'incomplete', 'incomplete_details' => ['reason' => 'content_filter']] + $openAi,
        'gemini content filter' => ['candidates' => [[
            'finishReason' => 'SAFETY',
            'content' => ['parts' => [['text' => 'Leftover text']]],
        ]]],
        'gemini blocked prompt' => ['promptFeedback' => ['blockReason' => 'SAFETY']],
        'anthropic refusal' => [
            'id' => 'msg_1',
            'model' => 'test',
            'stop_reason' => 'refusal',
            'content' => [['type' => 'text', 'text' => 'Leftover text']],
            'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
        ],
    };
}

dataset('unusable answers', [
    'openai refusal' => ['openai', 'gpt-5.6-luna', 'openai refusal'],
    'openai content filter' => ['openai', 'gpt-5.6-luna', 'openai content filter'],
    'gemini content filter' => ['gemini', 'gemini-3.5-flash-lite', 'gemini content filter'],
    'gemini blocked prompt' => ['gemini', 'gemini-3.5-flash-lite', 'gemini blocked prompt'],
    'anthropic refusal' => ['anthropic', 'claude-haiku-4-5', 'anthropic refusal'],
]);

beforeEach(function () {
    config(['yaffa.ai_allow_private_endpoints' => false, 'ai-documents.ocr.tesseract_enabled' => false]);
    Http::preventStrayRequests();
    $this->user = User::factory()->create();
    $this->document = AiDocument::factory()->for($this->user)->create();
    $this->makeConfig = fn (string $provider, string $model, array $attributes = []) => AiProviderConfig::factory()
        ->for($this->user)
        ->create(['provider' => $provider, 'model' => $model, 'vision_enabled' => true] + $attributes);
    $this->makeCompatibleConfig = fn (string $baseUrl) => ($this->makeConfig)('openai_compatible', 'my-model', ['base_url' => $baseUrl]);
});

it('uses JSON mode for OpenAI-compatible servers and a JSON schema for OpenAI', function () {
    Http::fake(['*' => Http::response(openAiAnswer('{"matches": [], "column_mappings": []}'))]);

    foreach ([($this->makeCompatibleConfig)('https://93.184.216.34/v1'), ($this->makeConfig)('openai', 'gpt-5.6-luna')] as $config) {
        app(AiStepGateway::class)->matchCategoriesBatch($config, $this->document, 'Prompt', false);
        app(AiImportProfileSuggestionService::class)->suggest($config, "Date,Amount\n2026-01-01,10");
    }

    expect(Http::recorded()->map(fn (array $pair) => $pair[0]['text']['format']['type'])->all())
        ->toBe(['json_object', 'json_object', 'json_schema', 'json_schema']);
});

it('treats an unusable answer as a provider failure in matching and extraction', function (string $provider, string $model, string $case) {
    Http::fake(['*' => Http::response(unusableAnswer($case))]);
    $config = ($this->makeConfig)($provider, $model);
    $gateway = app(AiStepGateway::class);

    expect(fn () => $gateway->matchPayeeId($config, $this->document, 'Prompt', false))
        ->toThrow(AiProviderFailureException::class, 'did not complete the response')
        ->and(fn () => $gateway->extractMainData($config, $this->document, 'Prompt', false))
        ->toThrow(AiProviderFailureException::class, 'did not complete the response')
        ->and(json_encode($this->document->fresh()->ai_chat_history))->not->toContain('Leftover text');
})->with('unusable answers');

it('treats an unusable answer as a provider failure in the CSV profile suggestion', function (string $provider, string $model, string $case) {
    Http::fake(['*' => Http::response(unusableAnswer($case))]);

    expect(fn () => app(AiImportProfileSuggestionService::class)->suggest(($this->makeConfig)($provider, $model), "Date,Amount\n2026-01-01,10"))
        ->toThrow(AiProviderFailureException::class, 'did not complete the response');
})->with('unusable answers');

it('never returns an unusable answer as image text', function (string $provider, string $model, string $case) {
    Http::fake(['*' => Http::response(unusableAnswer($case))]);
    $path = tempnam(sys_get_temp_dir(), 'ocr_');
    imagepng(imagecreatetruecolor(20, 20), $path);

    try {
        expect(fn () => (new OcrService())->extract($path, ($this->makeConfig)($provider, $model)))
            ->toThrow(RuntimeException::class, 'did not complete the response');
    } finally {
        unlink($path);
    }
})->with('unusable answers');

it('reports an unusable answer as a failed connection test', function (string $provider, string $model, string $case) {
    Http::fake(['*' => Http::response(unusableAnswer($case))]);
    Sanctum::actingAs($this->user, ['settings']);

    $this->postJson(route('api.v1.ai.config.test'), ['provider' => $provider, 'model' => $model, 'api_key' => 'sk-test-1234567890'])
        ->assertBadRequest()
        ->assertJsonPath('error.code', 'CONNECTION_FAILED');
})->with('unusable answers');

it('refuses redirects and pins the connection to the validated address', function () {
    config(['yaffa.ai_allow_private_endpoints' => true]);
    $sent = [];
    Http::fake(function ($request, array $options) use (&$sent) {
        $sent[] = ['url' => $request->url(), 'options' => $options];

        return Http::response('', 302, ['Location' => 'http://localhost:11434/elsewhere']);
    });
    $config = ($this->makeCompatibleConfig)('http://localhost:11434/v1');

    expect(fn () => app(AiStepGateway::class)->matchPayeeId($config, $this->document, 'Prompt', false))
        ->toThrow(AiProviderFailureException::class)
        ->and($sent)->toHaveCount(1)
        ->and($sent[0]['url'])->toBe('http://localhost:11434/v1/responses')
        ->and($sent[0]['options']['allow_redirects'])->toBeFalse()
        ->and($sent[0]['options']['curl'][CURLOPT_RESOLVE][0])->toStartWith('localhost:11434:');
});
