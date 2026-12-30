<?php

namespace App\Console\Commands;

use App\Enums\AiDocumentStatus;
use App\Jobs\AiProcessingJob;
use App\Models\AiDocument;
use App\Services\AiUserSettingsResolver;
use Exception;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:process-ai-documents {--limit=10 : Maximum number of documents to process in this run}')]
#[Description('Process AI documents that are ready for processing')]
class ProcessAiDocuments extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(AiUserSettingsResolver $settingsResolver): int
    {
        $limit = (int) $this->option('limit');

        // Documents of users with AI turned off stay queued, so they must not use up the limit of every run
        $documentIds = AiDocument::query()
            ->where('status', AiDocumentStatus::ReadyForProcessing->value)
            ->whereHas('user.aiUserSettings', fn ($settings) => $settings->where('ai_enabled', true))
            ->orderBy('created_at')
            ->limit($limit)
            ->pluck('id');

        if ($documentIds->isEmpty()) {
            $this->info('No documents ready for processing');

            return self::SUCCESS;
        }

        $this->info("Found {$documentIds->count()} document(s) ready for processing");

        $dispatched = 0;

        foreach ($documentIds as $documentId) {
            $document = null;

            try {
                $document = AiDocument::query()
                    ->with(['user.aiUserSettings'])
                    ->find($documentId);

                if (! $document) {
                    continue;
                }

                $resolvedSettings = $settingsResolver->resolveForUser($document->user);

                if (! (bool) ($resolvedSettings['ai_enabled'] ?? false)) {
                    $this->line("Skipped document #{$document->id} because AI processing is disabled for the user");

                    continue;
                }

                $claimed = AiDocument::query()
                    ->whereKey($documentId)
                    ->where('status', AiDocumentStatus::ReadyForProcessing->value)
                    ->update(['status' => AiDocumentStatus::Processing->value, 'status_changed_at' => now()]);

                if ($claimed === 0) {
                    continue;
                }

                $document = AiDocument::query()
                    ->with(['user.aiUserSettings'])
                    ->find($documentId);

                if (! $document) {
                    continue;
                }

                // Dispatch processing job
                AiProcessingJob::dispatch($document);
                $dispatched++;

                $this->line("✓ Dispatched processing job for document #{$document->id}");
            } catch (Exception $e) {
                $failedDocumentId = $document->id ?? $documentId;
                $this->error("✗ Failed to dispatch job for document #{$failedDocumentId}: {$e->getMessage()}");
            }
        }

        $this->info("Dispatched {$dispatched} processing job(s)");

        return self::SUCCESS;
    }
}
