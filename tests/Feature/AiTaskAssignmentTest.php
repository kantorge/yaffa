<?php

use App\Enums\AiTask;
use App\Exceptions\OcrUnavailableException;
use App\Models\AccountEntity;
use App\Models\AiDocument;
use App\Models\AiDocumentFile;
use App\Models\AiProviderConfig;
use App\Models\Category;
use App\Models\User;
use App\Services\AiTaskProviderResolver;
use App\Services\Import\AiImportProfileSuggestionService;
use App\Services\OcrService;
use App\Services\ProcessDocumentService;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

function aiTextAnswer(string $text): array
{
    return [
        'id' => 'resp_1',
        'model' => 'test',
        'status' => 'completed',
        'output' => [['type' => 'message', 'status' => 'completed', 'content' => [['type' => 'output_text', 'text' => $text, 'annotations' => []]]]],
        'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
    ];
}

/** Installs a Tesseract that prints the given text, or fails without one, and leaves a mark when it reads an image. */
function installTesseract(string $directory, ?string $text): void
{
    file_put_contents(
        "{$directory}/tesseract",
        "#!/bin/bash\n[ \"\$1\" = --version ] && exit 0\ntouch {$directory}/used\n" . ($text === null ? "exit 1\n" : "printf '%s' '{$text}'\n")
    );
    chmod("{$directory}/tesseract", 0755);
    config([
        'ai-documents.ocr.tesseract_enabled' => true,
        'ai-documents.ocr.tesseract_mode' => 'binary',
        'ai-documents.ocr.tesseract_binary.path' => "{$directory}/tesseract",
    ]);
}

beforeEach(function () {
    config(['yaffa.ai_allow_private_endpoints' => false, 'ai-documents.ocr.tesseract_enabled' => false]);
    Http::preventStrayRequests();
    $this->directory = sys_get_temp_dir() . '/' . uniqid('ai_task_');
    mkdir($this->directory);
    $this->image = "{$this->directory}/image.png";
    imagepng(imagecreatetruecolor(20, 20), $this->image);

    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user, ['settings']);
    $this->default = AiProviderConfig::factory()->for($this->user)->create();
    $this->makeProvider = fn (int $host, array $attributes = []) => AiProviderConfig::factory()->for($this->user)
        ->openAiCompatible("https://93.184.216.{$host}/v1")
        ->create($attributes + ['name' => "Server {$host}", 'vision_enabled' => true]);
    $this->assign = fn (array $assignments) => $this->patchJson(route('api.v1.ai.tasks.update'), ['assignments' => $assignments]);
    $this->resolver = app(AiTaskProviderResolver::class);
});

afterEach(function () {
    array_map('unlink', glob("{$this->directory}/*"));
    rmdir($this->directory);
});

it('lists the tasks in processing order and changes only the given ones', function () {
    installTesseract($this->directory, 'text');
    $provider = ($this->makeProvider)(34);

    $this->getJson(route('api.v1.ai.tasks.index'))->assertOk()
        ->assertJsonPath('*.task', ['ocr', 'document_extraction', 'record_matching', 'category_matching', 'import_profile_suggestion'])
        ->assertJsonPath('*.assignment', [null, null, null, null, null])
        ->assertJsonStructure(['*' => ['task', 'label', 'description', 'assignment']]);

    ($this->assign)(['ocr' => 'tesseract', 'category_matching' => $provider->id, 'document_extraction' => $provider->id])->assertOk()
        ->assertJsonPath('*.assignment', ['tesseract', $provider->id, null, $provider->id, null]);
    ($this->assign)(['document_extraction' => null, 'category_matching' => $this->default->id])->assertOk()
        ->assertJsonPath('*.assignment', ['tesseract', null, null, $this->default->id, null]);
    ($this->assign)(['ocr' => $provider->id, 'import_profile_suggestion' => $provider->id])->assertOk();

    $this->getJson(route('api.v1.ai.providers.index'))
        ->assertJsonPath('0.tasks', ['category_matching'])
        ->assertJsonPath('1.tasks', ['ocr', 'import_profile_suggestion']);
});

it('rejects an invalid assignment', function (Closure $assignments, string $field) {
    ($this->assign)($assignments->call($this))->assertJsonValidationErrors($field);

    expect($this->user->aiTaskAssignments()->count())->toBe(0);
})->with([
    'nothing' => [fn () => [], 'assignments'],
    'unknown task' => [fn () => ['chat' => $this->default->id], 'assignments'],
    'foreign provider' => [fn () => ['record_matching' => AiProviderConfig::factory()->create()->id], 'assignments.record_matching'],
    'not an ID' => [fn () => ['record_matching' => [$this->default->id]], 'assignments.record_matching'],
    'provider that cannot read images' => [fn () => ['ocr' => $this->default->id], 'assignments.ocr'],
    'unavailable Tesseract' => [fn () => ['ocr' => 'tesseract'], 'assignments.ocr'],
    'Tesseract for another task' => [function () {
        installTesseract($this->directory, 'text');

        return ['record_matching' => 'tesseract'];
    }, 'assignments.record_matching'],
]);

it('only allows reading the tasks in sandbox mode', function () {
    config(['yaffa.sandbox_mode' => true]);

    ($this->assign)(['record_matching' => $this->default->id])->assertForbidden()
        ->assertJsonPath('error.message', __('This action is not allowed in sandbox mode.'));

    expect($this->user->aiTaskAssignments()->count())->toBe(0);
    $this->getJson(route('api.v1.ai.tasks.index'))->assertOk();
});

it('resolves the assigned provider, and the default one without an assignment', function () {
    $provider = ($this->makeProvider)(34);
    ($this->assign)(['record_matching' => $provider->id])->assertOk();

    expect($this->resolver->providerFor($this->user, AiTask::RecordMatching)->id)->toBe($provider->id)
        ->and($this->resolver->providerFor($this->user, AiTask::CategoryMatching)->id)->toBe($this->default->id)
        ->and($this->resolver->providerFor(User::factory()->create(), AiTask::CategoryMatching))->toBeNull()
        ->and(fn () => $this->resolver->providerFor($this->user, AiTask::Ocr))->toThrow(LogicException::class);

    $provider->makeDefault();
    expect($this->resolver->providerFor($this->user, AiTask::CategoryMatching)->id)->toBe($provider->id);
});

it('resolves what may read images', function () {
    installTesseract($this->directory, 'text');
    $provider = ($this->makeProvider)(34);
    $choice = function (): array {
        ['allowTesseract' => $allowTesseract, 'provider' => $chosen] = $this->resolver->ocrChoice($this->user);

        return [$allowTesseract, $chosen?->id];
    };

    expect($choice->call($this))->toBe([true, $this->default->id]);

    ($this->assign)(['ocr' => 'tesseract']);
    expect($choice->call($this))->toBe([true, null]);

    ($this->assign)(['ocr' => $provider->id]);
    expect($choice->call($this))->toBe([false, $provider->id]);

    // Back to automatic, and never to "Tesseract only"
    $this->deleteJson(route('api.v1.ai.providers.destroy', $provider))->assertNoContent();
    expect($choice->call($this))->toBe([true, $this->default->id])
        ->and($this->user->aiTaskAssignments()->count())->toBe(0);
});

it('sends each step of a document to its own provider', function () {
    Storage::fake('local');
    $path = 'ai_documents/test.png';
    Storage::disk('local')->put($path, file_get_contents($this->image));
    $account = AccountEntity::factory()->asAccount($this->user)->create(['name' => 'Northbank Daily', 'alias' => null, 'active' => true]);
    AccountEntity::factory()->asAccount($this->user)->create(['name' => 'Northbank Savings', 'alias' => null, 'active' => true]);
    $category = Category::factory()->for($this->user)->create(['parent_id' => null, 'active' => true]);
    $document = AiDocument::factory()->for($this->user)->create(['status' => 'ready_for_processing', 'source_type' => 'manual_upload']);
    AiDocumentFile::factory()->create(['ai_document_id' => $document->id, 'file_path' => $path, 'file_type' => 'png']);

    ($this->assign)([
        'ocr' => ($this->makeProvider)(31)->id,
        'document_extraction' => ($this->makeProvider)(32)->id,
        'record_matching' => ($this->makeProvider)(33)->id,
        'category_matching' => ($this->makeProvider)(34)->id,
    ])->assertOk();
    $extraction = [
        'transaction_type' => 'withdrawal', 'account' => 'Northbank', 'account_from' => null, 'account_to' => null, 'payee' => null,
        'date' => '2026-12-01', 'amount' => 5, 'currency' => 'EUR', 'transaction_items' => [['description' => 'milk', 'amount' => 5]],
    ];
    $matches = ['matches' => [['item_index' => 0, 'recommended_category_id' => $category->id, 'confidence_score' => 0.9]]];
    Http::fake([
        '93.184.216.31/*' => Http::response(aiTextAnswer('Receipt text')),
        '93.184.216.32/*' => Http::response(aiTextAnswer(json_encode($extraction))),
        '93.184.216.33/*' => Http::response(aiTextAnswer((string) $account->id)),
        '93.184.216.34/*' => Http::response(aiTextAnswer(json_encode($matches))),
    ]);

    $data = app(ProcessDocumentService::class)->process($document)['transaction_data'];

    expect(Http::recorded()->map(fn (array $pair) => parse_url($pair[0]->url(), PHP_URL_HOST))->all())
        ->toBe(['93.184.216.31', '93.184.216.32', '93.184.216.33', '93.184.216.34'])
        ->and($data['config']['account_from_id'])->toBe($account->id)
        ->and($data['transaction_items'][0]['recommended_category_id'])->toBe($category->id);
});

it('checks the models of all steps before sending anything', function () {
    $document = AiDocument::factory()->for($this->user)->create(['status' => 'ready_for_processing']);
    ($this->assign)(['category_matching' => AiProviderConfig::factory()->for($this->user)->create(['model' => 'removed-model'])->id])->assertOk();

    expect(fn () => app(ProcessDocumentService::class)->process($document))->toThrow(Exception::class, '"removed-model" is no longer available')
        ->and($document->fresh()->status)->toBe('processing_failed');
});

it('uses the assigned provider for the CSV profile suggestion', function () {
    $provider = ($this->makeProvider)(34);
    ($this->assign)(['import_profile_suggestion' => $provider->id])->assertOk();
    $this->mock(AiImportProfileSuggestionService::class)->shouldReceive('suggest')->once()
        ->withArgs(fn (AiProviderConfig $config) => $config->id === $provider->id)
        ->andReturn([]);
    Sanctum::actingAs($this->user, ['write']);

    $this->postJson(route('api.v1.imports.file-profiles.suggest'), ['file' => UploadedFile::fake()->createWithContent('a.csv', "Date,Amount\n2026-01-01,1")])
        ->assertOk();
});

it('never uses Tesseract when a provider is chosen for reading images', function () {
    installTesseract($this->directory, 'from Tesseract');
    Http::fake(['*' => Http::sequence([Http::response(aiTextAnswer('from the provider')), Http::response('', 500)])]);
    $provider = ($this->makeProvider)(34);

    expect((new OcrService())->extract($this->image, $provider, allowTesseract: false))->toBe('from the provider')
        ->and(fn () => (new OcrService())->extract($this->image, $provider, allowTesseract: false))
        ->toThrow(OcrUnavailableException::class, 'Reading an image with Server 34 failed');

    $provider->update(['vision_enabled' => false]);
    expect(fn () => (new OcrService())->extract($this->image, $provider, allowTesseract: false))
        ->toThrow(OcrUnavailableException::class, 'Server 34 is selected for reading images')
        ->and(file_exists("{$this->directory}/used"))->toBeFalse();
    Http::assertSentCount(2);
});

it('never sends images to a provider when Tesseract is chosen', function () {
    Http::fake();
    Storage::fake('local');
    Storage::disk('local')->put('ai_documents/test.png', file_get_contents($this->image));
    $this->default->update(['vision_enabled' => true]);
    installTesseract($this->directory, null);
    ($this->assign)(['ocr' => 'tesseract'])->assertOk();
    $process = function (): void {
        $document = AiDocument::factory()->for($this->user)->create(['status' => 'ready_for_processing']);
        AiDocumentFile::factory()->create(['ai_document_id' => $document->id, 'file_path' => 'ai_documents/test.png', 'file_type' => 'png']);
        app(ProcessDocumentService::class)->process($document);
    };

    expect(fn () => $process->call($this))->toThrow(OcrUnavailableException::class, 'Tesseract could not read an image');

    config(['ai-documents.ocr.tesseract_enabled' => false]);
    expect(fn () => $process->call($this))->toThrow(OcrUnavailableException::class, 'Tesseract is not available');

    Http::assertNothingSent();
});

it('falls back from Tesseract to the default provider when nothing is chosen', function () {
    installTesseract($this->directory, null);
    Http::fake(['*' => Http::response(aiTextAnswer('from the provider'))]);
    $this->default->update(['vision_enabled' => true]);

    expect((new OcrService())->extract($this->image, $this->default))->toBe('from the provider')
        ->and(file_exists("{$this->directory}/used"))->toBeTrue();
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'openai.com'));
});
