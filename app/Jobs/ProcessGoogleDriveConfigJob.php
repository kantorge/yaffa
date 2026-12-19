<?php

namespace App\Jobs;

use App\Events\DocumentImported;
use App\Models\AiDocument;
use App\Models\AiDocumentFile;
use App\Models\GoogleDriveConfig;
use App\Notifications\GoogleDriveImportFailed;
use App\Notifications\GoogleDriveImportSuccess;
use App\Services\AiUserSettingsResolver;
use App\Services\GoogleDriveService;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

#[Tries(3)]
#[Timeout(300)]
class ProcessGoogleDriveConfigJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public int $configId,
        public bool $isManual = false
    ) {
    }

    public function handle(GoogleDriveService $driveService): void
    {
        $config = GoogleDriveConfig::find($this->configId);

        if (! $config || ! $config->enabled) {
            return;
        }

        $user = $config->user;

        $credentials = json_decode($config->service_account_json, true);
        $allowedTypes = config('ai-documents.file_upload.allowed_types', []);
        $maxFileSizeMb = config('ai-documents.file_upload.max_file_size_mb', 20);
        $maxFileSizeBytes = $maxFileSizeMb * 1024 * 1024;

        try {
            $newFiles = $driveService->listNewFiles($config, !$this->isManual);

            // A full listing shows which of the earlier cleanup failures the owner has dealt with since
            if ($this->isManual || $config->last_sync_at === null) {
                $config->cleanup_failures = array_values(array_filter(
                    $config->cleanup_failures ?? [],
                    fn (array $failure) => in_array($failure['id'], array_column($newFiles, 'id'), true),
                ));
            }

            $stats = [
                'imported' => 0,
                'skipped_existing' => 0,
                'skipped_unsupported' => 0,
                'skipped_too_large' => 0,
                'failed_downloads' => 0,
                'cleanup_failures' => 0,
            ];

            foreach ($newFiles as $file) {
                // Skip if already imported
                if (AiDocument::where('google_drive_file_id', $file['id'])->exists()) {
                    Log::debug('File already imported, skipping', ['file_id' => $file['id']]);
                    $stats['skipped_existing']++;
                    continue;
                }

                // Skip unsupported file types
                $ext = mb_strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                if (! in_array($ext, $allowedTypes)) {
                    Log::debug('File type not allowed, skipping', ['file_id' => $file['id'], 'file_type' => $ext]);
                    $stats['skipped_unsupported']++;
                    continue;
                }

                // Download file
                $fileName = $this->safeFileName($file['name']);
                $storagePath = "ai_documents/{$user->id}/" . Str::uuid() . "/{$fileName}";
                $fullPath = storage_path('app/' . $storagePath);

                try {
                    // Ensure directory exists before downloading
                    mkdir(dirname($fullPath), 0755, true);
                    $driveService->downloadFile($file['id'], $credentials, $fullPath);
                } catch (Exception $e) {
                    Log::error('Failed to download file from Google Drive', ['file_id' => $file['id'], 'error' => $e->getMessage()]);
                    $stats['failed_downloads']++;
                    continue;
                }

                // Check file size
                if (filesize($fullPath) > $maxFileSizeBytes) {
                    Storage::delete($storagePath);
                    $stats['skipped_too_large']++;
                    continue;
                }

                // Create AiDocument
                $aiDocument = $user->aiDocuments()->create([
                    'status' => 'ready_for_processing',
                    'source_type' => 'google_drive',
                    'google_drive_file_id' => $file['id'],
                    'content_hash' => AiDocument::hashFiles([hash_file('sha256', $fullPath)]),
                ]);

                /** @var AiDocument $aiDocument */

                // Create AiDocumentFile
                AiDocumentFile::create([
                    'ai_document_id' => $aiDocument->id,
                    'file_path' => $storagePath,
                    'file_name' => $fileName,
                    'file_type' => $ext,
                ]);

                // Fire event
                event(new DocumentImported($aiDocument));
                $stats['imported']++;

                // Run post-import file disposition if actions are configured
                if (! empty($config->post_import_actions)) {
                    try {
                        $dispositionResult = $driveService->attemptDisposition(
                            $config,
                            $file['id'],
                            $file['name'],
                            $config->folder_id
                        );

                        if (! $dispositionResult->success) {
                            $stats['cleanup_failures']++;
                            $this->recordCleanupFailure($config, $file, $dispositionResult->failureReasons);
                        }
                    } catch (Throwable $e) {
                        $stats['cleanup_failures']++;
                        $this->recordCleanupFailure($config, $file, ['exception' => $e->getMessage()]);
                    }
                }
            }

            // Success: reset error state and update sync time
            $config->last_sync_at = now();
            $config->error_count = 0;
            $config->last_error = null;
            $config->save();

            if ($stats['imported'] > 0) {
                $user->notify(new GoogleDriveImportSuccess($config, $stats, app(AiUserSettingsResolver::class)->isEnabledForUser($user)));
            }
        } catch (Throwable $e) {
            // Error: increment counter and potentially disable
            $config->error_count = ($config->error_count ?? 0) + 1;
            $config->last_error = $e->getMessage();

            if ($e instanceof \Google\Service\Exception && in_array($e->getCode(), [401, 403])) {
                $config->enabled = false;
            }

            $config->save();

            $user->notify(new GoogleDriveImportFailed($config, $e->getMessage(), $this->isManual));

            Log::error('Google Drive config processing failed', ['config_id' => $config->id, 'error' => $e->getMessage()]);

            throw $e;
        }
    }

    /**
     * Kept on the config for the Drive settings page: the email only tells how many files there are. Saved
     * together with the outcome of the run.
     *
     * @param  array{id: string, name: string}  $file
     * @param  array<string, string>  $reasons
     */
    private function recordCleanupFailure(GoogleDriveConfig $config, array $file, array $reasons): void
    {
        $config->cleanup_failures = [
            ...($config->cleanup_failures ?? []),
            ['id' => $file['id'], 'name' => $file['name'], 'reasons' => $reasons],
        ];
    }

    /**
     * A Drive file name can be set by anyone with write access to the monitored folder and becomes
     * part of the storage path, so only its last segment (without control characters) is used. The
     * caller has already checked the extension, so the result always ends in an allowed one.
     */
    private function safeFileName(string $name): string
    {
        return preg_replace('/[\x00-\x1F\x7F]/', '', basename(str_replace('\\', '/', $name)));
    }
}
