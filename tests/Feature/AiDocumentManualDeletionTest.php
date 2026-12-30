<?php

use App\Models\AiDocument;
use App\Models\AiDocumentFile;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('local');
    $this->user = User::factory()->create();
    $this->document = AiDocument::factory()->for($this->user)->create();
    $this->path = "ai_documents/{$this->user->id}/{$this->document->id}/receipt.txt";
    Storage::disk('local')->put($this->path, 'content');
    AiDocumentFile::factory()->for($this->document)->create(['file_path' => $this->path]);
    Sanctum::actingAs($this->user, ['*']);
});

it('removes only the own files of a deleted document', function () {
    $foreign = 'ai_documents/' . ($this->user->id + 1) . '/1/theirs.txt';
    Storage::disk('local')->put($foreign, 'content');
    AiDocumentFile::factory()->for($this->document)->create(['file_path' => $foreign]);

    $this->deleteJson(route('api.v1.documents.destroy', ['aiDocument' => $this->document]))->assertNoContent();

    $this->assertDatabaseMissing('ai_documents', ['id' => $this->document->id]);
    Storage::disk('local')->assertMissing($this->path);
    Storage::disk('local')->assertExists($foreign);
});

it('keeps a document when its files cannot be deleted', function () {
    $disk = Mockery::mock(Storage::disk('local'));
    $disk->shouldReceive('delete')->andReturn(false);
    Storage::shouldReceive('disk')->with('local')->andReturn($disk);

    $this->deleteJson(route('api.v1.documents.destroy', ['aiDocument' => $this->document]))->assertServerError();

    $this->assertDatabaseHas('ai_documents', ['id' => $this->document->id]);
    $this->assertDatabaseCount('ai_document_files', 1);
});
