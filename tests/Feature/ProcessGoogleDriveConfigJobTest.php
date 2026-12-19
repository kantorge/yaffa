<?php

namespace Tests\Feature;

use App\Events\DocumentImported;
use App\Jobs\ProcessGoogleDriveConfigJob;
use App\Models\AiDocument;
use App\Models\AiDocumentFile;
use App\Models\AiUserSettings;
use App\Models\GoogleDriveConfig;
use App\Models\User;
use App\Notifications\GoogleDriveImportFailed;
use App\Notifications\GoogleDriveImportSuccess;
use App\Services\AiUserSettingsResolver;
use App\Services\GoogleDriveService;
use App\Services\DispositionResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\MockObject\Stub;
use Tests\TestCase;
use Exception;

class ProcessGoogleDriveConfigJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Event::fake();
        Notification::fake();
    }

    public function test_job_skips_execution_when_config_not_found(): void
    {
        $mock = $this->createMockService(['listNewFiles' => fn () => throw new Exception('Should not be called')]);
        $this->instance(GoogleDriveService::class, $mock);

        $this->runJob(999);

        Event::assertNotDispatched(DocumentImported::class);
    }

    public function test_job_skips_execution_when_config_disabled(): void
    {
        $user = $this->createUserWithAiEnabled();
        $config = GoogleDriveConfig::factory()->create(['user_id' => $user->id, 'enabled' => false]);

        $mock = $this->createMockService(['listNewFiles' => fn () => throw new Exception('Should not be called')]);
        $this->instance(GoogleDriveService::class, $mock);

        $this->runJob($config->id);

        Event::assertNotDispatched(DocumentImported::class);
    }

    public function test_job_imports_single_file_and_creates_ai_document(): void
    {
        $user = $this->createUserWithAiEnabled();
        $config = GoogleDriveConfig::factory()->neverSynced()->create([
            'user_id' => $user->id,
            'enabled' => true,
        ]);

        $mock = $this->createMockService([
            'listNewFiles' => [
                [
                    'id' => 'file-123',
                    'name' => 'receipt.pdf',
                    'mimeType' => 'application/pdf',
                    'modifiedTime' => '2026-02-06T10:00:00Z',
                ],
            ],
            'downloadFile' => function ($fileId, $creds, $dest) {
                if (!file_exists(dirname($dest))) {
                    mkdir(dirname($dest), 0755, true);
                }
                file_put_contents($dest, 'fake pdf content');
            },
        ]);
        $this->instance(GoogleDriveService::class, $mock);

        $this->runJob($config->id);

        $this->assertDatabaseHas('ai_documents', [
            'user_id' => $user->id,
            'source_type' => 'google_drive',
            'google_drive_file_id' => 'file-123',
            'status' => 'ready_for_processing',
        ]);

        $this->assertDatabaseHas('ai_document_files', [
            'file_name' => 'receipt.pdf',
            'file_type' => 'pdf',
        ]);

        Event::assertDispatched(
            DocumentImported::class,
            fn (DocumentImported $event) => $event->aiDocument->google_drive_file_id === 'file-123'
        );

        $config->refresh();
        $this->assertNotNull($config->last_sync_at);
        $this->assertSame(0, $config->error_count);
        $this->assertNull($config->last_error);
    }

    public function test_job_skips_unsupported_file_types(): void
    {
        config([
            'ai-documents.file_upload.allowed_types' => ['pdf', 'jpg', 'jpeg', 'png', 'txt'],
        ]);

        $user = $this->createUserWithAiEnabled();
        $config = GoogleDriveConfig::factory()->neverSynced()->create([
            'user_id' => $user->id,
            'enabled' => true,
        ]);

        $mock = $this->createMockService([
            'listNewFiles' => [
                ['id' => 'file-1', 'name' => 'document.docx', 'mimeType' => 'application/vnd.openxmlformats', 'modifiedTime' => '2026-02-06T10:00:00Z'],
                ['id' => 'file-2', 'name' => 'script.exe', 'mimeType' => 'application/x-msdownload', 'modifiedTime' => '2026-02-06T10:00:00Z'],
            ],
            'downloadFile' => fn () => throw new Exception('Should not be called'),
        ]);
        $this->instance(GoogleDriveService::class, $mock);

        $this->runJob($config->id);

        $this->assertDatabaseMissing('ai_documents', ['google_drive_file_id' => 'file-1']);
        $this->assertDatabaseMissing('ai_documents', ['google_drive_file_id' => 'file-2']);
        Event::assertNotDispatched(DocumentImported::class);
    }

    public function test_job_skips_files_already_imported(): void
    {
        $user = $this->createUserWithAiEnabled();
        $config = GoogleDriveConfig::factory()->neverSynced()->create([
            'user_id' => $user->id,
            'enabled' => true,
        ]);

        $user->aiDocuments()->create([
            'status' => 'ready_for_processing',
            'source_type' => 'google_drive',
            'google_drive_file_id' => 'file-123',
        ]);

        $mock = $this->createMockService([
            'listNewFiles' => [
                ['id' => 'file-123', 'name' => 'duplicate.pdf', 'mimeType' => 'application/pdf', 'modifiedTime' => '2026-02-06T10:00:00Z'],
            ],
            'downloadFile' => fn () => throw new Exception('Should not be called'),
        ]);
        $this->instance(GoogleDriveService::class, $mock);

        $this->runJob($config->id);

        $this->assertSame(1, AiDocument::count());
        Event::assertNotDispatched(DocumentImported::class);
    }

    public function test_job_skips_files_exceeding_size_limit(): void
    {
        config([
            'ai-documents.file_upload.max_file_size_mb' => 20,
        ]);

        $user = $this->createUserWithAiEnabled();
        $config = GoogleDriveConfig::factory()->neverSynced()->create([
            'user_id' => $user->id,
            'enabled' => true,
        ]);

        $mock = $this->createMockService([
            'listNewFiles' => [
                ['id' => 'file-big', 'name' => 'large.pdf', 'mimeType' => 'application/pdf', 'modifiedTime' => '2026-02-06T10:00:00Z'],
            ],
            'downloadFile' => function ($fileId, $creds, $dest) {
                if (!file_exists(dirname($dest))) {
                    mkdir(dirname($dest), 0755, true);
                }
                // Create a file larger than 20MB
                $handle = fopen($dest, 'w');
                fseek($handle, (21 * 1024 * 1024) - 1, SEEK_SET);
                fwrite($handle, 'x');
                fclose($handle);
            },
        ]);
        $this->instance(GoogleDriveService::class, $mock);

        $this->runJob($config->id);

        $this->assertDatabaseMissing('ai_documents', ['google_drive_file_id' => 'file-big']);
        Event::assertNotDispatched(DocumentImported::class);
    }

    public function test_job_continues_after_download_failure(): void
    {
        $user = $this->createUserWithAiEnabled();
        $config = GoogleDriveConfig::factory()->neverSynced()->create([
            'user_id' => $user->id,
            'enabled' => true,
        ]);

        $downloadCallCount = 0;
        $mock = $this->createMockService([
            'listNewFiles' => [
                ['id' => 'file-fail', 'name' => 'fail.pdf', 'mimeType' => 'application/pdf', 'modifiedTime' => '2026-02-06T10:00:00Z'],
                ['id' => 'file-ok', 'name' => 'success.pdf', 'mimeType' => 'application/pdf', 'modifiedTime' => '2026-02-06T10:00:00Z'],
            ],
            'downloadFile' => function ($fileId, $creds, $dest) use (&$downloadCallCount) {
                $downloadCallCount++;
                if ($fileId === 'file-fail') {
                    throw new Exception('Download failed');
                }
                if (!file_exists(dirname($dest))) {
                    mkdir(dirname($dest), 0755, true);
                }
                file_put_contents($dest, 'pdf content');
            },
        ]);
        $this->instance(GoogleDriveService::class, $mock);

        $this->runJob($config->id);

        $this->assertSame(2, $downloadCallCount);
        $this->assertDatabaseMissing('ai_documents', ['google_drive_file_id' => 'file-fail']);
        $this->assertDatabaseHas('ai_documents', ['google_drive_file_id' => 'file-ok']);

        Event::assertDispatched(
            DocumentImported::class,
            fn (DocumentImported $event) => $event->aiDocument->google_drive_file_id === 'file-ok'
        );
    }

    public function test_job_runs_disposition_when_post_import_actions_configured(): void
    {
        $user = $this->createUserWithAiEnabled();
        $config = GoogleDriveConfig::factory()->neverSynced()->create([
            'user_id' => $user->id,
            'enabled' => true,
            'post_import_actions' => ['delete'],
        ]);

        $dispositionCallCount = 0;
        $mock = $this->createMockService([
            'listNewFiles' => [
                ['id' => 'file-123', 'name' => 'receipt.pdf', 'mimeType' => 'application/pdf', 'modifiedTime' => '2026-02-06T10:00:00Z'],
            ],
            'downloadFile' => function ($fileId, $creds, $dest) {
                if (!file_exists(dirname($dest))) {
                    mkdir(dirname($dest), 0755, true);
                }
                file_put_contents($dest, 'pdf content');
            },
            'attemptDisposition' => function ($cfg, $fileId, $fileName, $parentId) use (&$dispositionCallCount) {
                $dispositionCallCount++;
                return new DispositionResult(true, 'delete', []);
            },
        ]);
        $this->instance(GoogleDriveService::class, $mock);

        $this->runJob($config->id);

        $this->assertSame(1, $dispositionCallCount);
        $this->assertDatabaseHas('ai_documents', ['google_drive_file_id' => 'file-123']);
    }

    public function test_job_continues_after_disposition_failure(): void
    {
        $user = $this->createUserWithAiEnabled();
        $config = GoogleDriveConfig::factory()->neverSynced()->create([
            'user_id' => $user->id,
            'enabled' => true,
            'post_import_actions' => ['delete'],
        ]);

        $mock = $this->createMockService([
            'listNewFiles' => [
                ['id' => 'file-123', 'name' => 'receipt.pdf', 'mimeType' => 'application/pdf', 'modifiedTime' => '2026-02-06T10:00:00Z'],
            ],
            'downloadFile' => function ($fileId, $creds, $dest) {
                if (!file_exists(dirname($dest))) {
                    mkdir(dirname($dest), 0755, true);
                }
                file_put_contents($dest, 'pdf content');
            },
            'attemptDisposition' => fn (...$args) => new DispositionResult(false, null, ['delete' => 'Permission denied']),
        ]);
        $this->instance(GoogleDriveService::class, $mock);

        $this->runJob($config->id);

        // Document should still be created even if deletion fails
        $this->assertDatabaseHas('ai_documents', ['google_drive_file_id' => 'file-123']);
        // ...and the owner can see which file was left in the folder, and why
        $this->assertSame([['id' => 'file-123', 'name' => 'receipt.pdf', 'reasons' => ['delete' => 'Permission denied']]], $config->fresh()->cleanup_failures);
    }

    public function test_job_continues_after_disposition_exception(): void
    {
        $user = $this->createUserWithAiEnabled();
        $config = GoogleDriveConfig::factory()->neverSynced()->create([
            'user_id' => $user->id,
            'enabled' => true,
            'post_import_actions' => ['delete'],
        ]);

        $mock = $this->createMockService([
            'listNewFiles' => [
                ['id' => 'file-123', 'name' => 'receipt.pdf', 'mimeType' => 'application/pdf', 'modifiedTime' => '2026-02-06T10:00:00Z'],
            ],
            'downloadFile' => function ($fileId, $creds, $dest) {
                if (!file_exists(dirname($dest))) {
                    mkdir(dirname($dest), 0755, true);
                }
                file_put_contents($dest, 'pdf content');
            },
            'attemptDisposition' => fn (...$args) => throw new Exception('Disposition crashed'),
        ]);
        $this->instance(GoogleDriveService::class, $mock);

        $this->runJob($config->id);

        // Document should still be created even if disposition throws
        $this->assertDatabaseHas('ai_documents', ['google_drive_file_id' => 'file-123']);
        // ...and the owner can see which file was left in the folder, and why
        $this->assertSame([['id' => 'file-123', 'name' => 'receipt.pdf', 'reasons' => ['exception' => 'Disposition crashed']]], $config->fresh()->cleanup_failures);
    }

    public function test_only_a_full_listing_drops_cleanup_failures_no_longer_in_the_folder(): void
    {
        $user = $this->createUserWithAiEnabled();
        $left = ['id' => 'left', 'name' => 'left.pdf', 'reasons' => ['delete' => 'Permission denied']];
        $removed = ['id' => 'removed', 'name' => 'removed.pdf', 'reasons' => ['delete' => 'Permission denied']];
        $config = GoogleDriveConfig::factory()->create(['user_id' => $user->id, 'enabled' => true, 'last_sync_at' => now()->subDay()]);
        $config->cleanup_failures = [$left, $removed];
        $config->save();
        AiDocument::factory()->create(['user_id' => $user->id, 'google_drive_file_id' => 'left']);

        $this->instance(GoogleDriveService::class, $this->createMockService([
            'listNewFiles' => [['id' => 'left', 'name' => 'left.pdf', 'mimeType' => 'application/pdf', 'modifiedTime' => '2026-02-06T10:00:00Z']],
        ]));

        $this->runJob($config->id);
        $this->assertEquals([$left, $removed], $config->fresh()->cleanup_failures);

        (new ProcessGoogleDriveConfigJob($config->id, true))->handle(app(GoogleDriveService::class));
        $this->assertEquals([$left], $config->fresh()->cleanup_failures);
    }

    public function test_job_handles_api_errors_gracefully(): void
    {
        $user = $this->createUserWithAiEnabled();
        $config = GoogleDriveConfig::factory()->neverSynced()->create([
            'user_id' => $user->id,
            'enabled' => true,
        ]);

        $mock = $this->createMockService([
            'listNewFiles' => fn () => throw new Exception('API Error'),
        ]);
        $this->instance(GoogleDriveService::class, $mock);

        $this->expectException(Exception::class);

        $this->runJob($config->id);

        $config->refresh();
        $this->assertSame(1, $config->error_count);
        $this->assertStringContainsString('API Error', $config->last_error);
    }

    public function test_job_increments_error_count_on_repeated_errors(): void
    {
        $user = $this->createUserWithAiEnabled();
        $config = GoogleDriveConfig::factory()->create([
            'user_id' => $user->id,
            'enabled' => true,
            'error_count' => 2,
        ]);

        $mock = $this->createMockService([
            'listNewFiles' => fn () => throw new Exception('Network timeout'),
        ]);
        $this->instance(GoogleDriveService::class, $mock);

        try {
            $this->runJob($config->id);
        } catch (Exception) {
            // Expected
        }

        $config->refresh();
        $this->assertTrue($config->enabled); // Still enabled for non-auth errors
        $this->assertSame(3, $config->error_count);
    }

    public function test_job_resets_error_count_on_success(): void
    {
        $user = $this->createUserWithAiEnabled();
        $config = GoogleDriveConfig::factory()->neverSynced()->create([
            'user_id' => $user->id,
            'enabled' => true,
            'error_count' => 2,
            'last_error' => 'Previous error',
        ]);

        $mock = $this->createMockService([
            'listNewFiles' => [
                ['id' => 'file-123', 'name' => 'receipt.pdf', 'mimeType' => 'application/pdf', 'modifiedTime' => '2026-02-06T10:00:00Z'],
            ],
            'downloadFile' => function ($fileId, $creds, $dest) {
                if (!file_exists(dirname($dest))) {
                    mkdir(dirname($dest), 0755, true);
                }
                file_put_contents($dest, 'pdf content');
            },
        ]);
        $this->instance(GoogleDriveService::class, $mock);

        $this->runJob($config->id);

        $config->refresh();
        $this->assertSame(0, $config->error_count);
        $this->assertNull($config->last_error);
    }

    public function test_job_sends_success_notification(): void
    {
        $user = $this->createUserWithAiEnabled();
        $config = GoogleDriveConfig::factory()->neverSynced()->create([
            'user_id' => $user->id,
            'enabled' => true,
        ]);

        $mock = $this->createMockService([
            'listNewFiles' => [
                ['id' => 'file-123', 'name' => 'receipt.pdf', 'mimeType' => 'application/pdf', 'modifiedTime' => '2026-02-06T10:00:00Z'],
            ],
            'downloadFile' => function ($fileId, $creds, $dest) {
                if (!file_exists(dirname($dest))) {
                    mkdir(dirname($dest), 0755, true);
                }
                file_put_contents($dest, 'pdf content');
            },
        ]);
        $this->instance(GoogleDriveService::class, $mock);

        $this->runJob($config->id);

        $this->assertDatabaseHas('ai_documents', ['google_drive_file_id' => 'file-123']);
        Notification::assertSentTo($user, GoogleDriveImportSuccess::class);
    }

    public function test_job_does_not_send_success_notification_when_nothing_imported(): void
    {
        $user = $this->createUserWithAiEnabled();
        $config = GoogleDriveConfig::factory()->neverSynced()->create([
            'user_id' => $user->id,
            'enabled' => true,
        ]);

        $mock = $this->createMockService([
            'listNewFiles' => [
                ['id' => 'file-1', 'name' => 'unsupported.exe', 'mimeType' => 'application/octet-stream', 'modifiedTime' => '2026-02-06T10:00:00Z'],
            ],
            'downloadFile' => fn () => throw new Exception('Should not be called'),
        ]);
        $this->instance(GoogleDriveService::class, $mock);

        $this->runJob($config->id);

        Notification::assertNotSentTo($user, GoogleDriveImportSuccess::class);
    }

    public function test_job_sends_failure_notification(): void
    {
        $user = $this->createUserWithAiEnabled();
        $config = GoogleDriveConfig::factory()->neverSynced()->create([
            'user_id' => $user->id,
            'enabled' => true,
        ]);

        $mock = $this->createMockService([
            'listNewFiles' => fn () => throw new Exception('API Error'),
        ]);
        $this->instance(GoogleDriveService::class, $mock);

        try {
            $this->runJob($config->id);
        } catch (Exception) {
            // Expected
        }

        Notification::assertSentTo($user, GoogleDriveImportFailed::class);
    }

    public function test_job_imports_files_when_ai_processing_is_disabled(): void
    {
        $user = User::factory()->create();
        AiUserSettings::factory()->create(['user_id' => $user->id, 'ai_enabled' => false]);

        $config = GoogleDriveConfig::factory()->neverSynced()->create([
            'user_id' => $user->id,
            'enabled' => true,
        ]);

        $mock = $this->createMockService([
            'listNewFiles' => [
                ['id' => 'file-off', 'name' => 'receipt.pdf', 'mimeType' => 'application/pdf', 'modifiedTime' => '2026-02-06T10:00:00Z'],
            ],
            'downloadFile' => function ($fileId, $creds, $dest) {
                if (! file_exists(dirname($dest))) {
                    mkdir(dirname($dest), 0755, true);
                }
                file_put_contents($dest, 'fake pdf content');
            },
        ]);
        $this->instance(GoogleDriveService::class, $mock);

        $this->runJob($config->id);

        $this->assertDatabaseHas('ai_documents', [
            'user_id' => $user->id,
            'google_drive_file_id' => 'file-off',
            'status' => 'ready_for_processing',
        ]);
        Event::assertDispatched(DocumentImported::class);
    }

    public function test_job_keeps_path_like_drive_file_names_inside_the_documents_own_directory(): void
    {
        $user = $this->createUserWithAiEnabled();
        $config = GoogleDriveConfig::factory()->neverSynced()->create([
            'user_id' => $user->id,
            'enabled' => true,
        ]);
        $userDirectory = storage_path("app/ai_documents/{$user->id}") . '/';
        $directories = [];

        $mock = $this->createMockService([
            'listNewFiles' => [
                ['id' => 'file-up', 'name' => '../../../../../public/planted.pdf', 'mimeType' => 'application/pdf', 'modifiedTime' => '2026-02-06T10:00:00Z'],
                ['id' => 'file-win', 'name' => '..\\..\\windows.png', 'mimeType' => 'image/png', 'modifiedTime' => '2026-02-06T10:00:00Z'],
            ],
            'downloadFile' => function ($fileId, $creds, $dest) use ($userDirectory, &$directories) {
                // Never write outside the user's directory, so a regression cannot plant a file
                if (! str_starts_with($dest, $userDirectory) || str_contains($dest, '..')) {
                    throw new Exception("Unsafe destination {$dest}");
                }

                $directories[] = dirname($dest);
                file_put_contents($dest, 'content');
            },
        ]);
        $this->instance(GoogleDriveService::class, $mock);

        $this->runJob($config->id);

        // The job writes below the real storage path, not the faked disk
        foreach ($directories as $directory) {
            File::deleteDirectory($directory);
        }

        $this->assertDatabaseCount('ai_documents', 2);
        $this->assertDatabaseHas('ai_document_files', ['file_name' => 'planted.pdf']);
        $this->assertDatabaseHas('ai_document_files', ['file_name' => 'windows.png']);

        foreach (['planted.pdf', 'windows.png'] as $name) {
            $this->assertMatchesRegularExpression(
                '#^ai_documents/' . $user->id . '/[0-9a-f-]{36}/' . preg_quote($name, '#') . '$#',
                AiDocumentFile::where('file_name', $name)->value('file_path')
            );
        }
    }

    /**
     * Helper to create a mock service with expected method returns/behaviors
     */
    private function createMockService(array $methods): Stub
    {
        $mock = $this->createStub(GoogleDriveService::class);

        foreach ($methods as $method => $behavior) {
            if (is_callable($behavior)) {
                $mock->method($method)->willReturnCallback($behavior);
            } else {
                $mock->method($method)->willReturn($behavior);
            }
        }

        return $mock;
    }

    private function createUserWithAiEnabled(): User
    {
        $user = User::factory()->create();
        AiUserSettings::factory()->enabled()->create(['user_id' => $user->id]);

        return $user;
    }

    private function runJob(int $configId): void
    {
        (new ProcessGoogleDriveConfigJob($configId))->handle(
            app(GoogleDriveService::class),
            app(AiUserSettingsResolver::class),
        );
    }
}
