<?php

namespace App\Jobs;

use App\Enums\AiDocumentStatus;
use App\Mail\AiDocumentsAwaitingAction;
use App\Models\AiDocument;
use App\Models\User;
use App\Services\AiDocumentDeletionService;
use App\Services\AiUserSettingsResolver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Applies the user's AI document retention setting (`document_retention_days`) to their documents.
 *
 * Documents in a terminal status (finalized, auto-recorded, duplicate, dismissed) past the retention
 * period are deleted together with their files (and the emptied per-document directories) and any
 * received email. Old documents that are not terminal are never deleted; the user gets one reminder
 * email per run instead.
 */
class CleanupOldAiDocuments implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly int $userId)
    {
    }

    public function handle(AiUserSettingsResolver $aiUserSettingsResolver, AiDocumentDeletionService $deletionService): void
    {
        $user = User::query()->find($this->userId);
        $retentionDays = $user === null
            ? 0
            : (int) $aiUserSettingsResolver->resolveForUser($user)['document_retention_days'];

        if ($retentionDays <= 0) {
            return;
        }

        $cutoff = now()->subDays($retentionDays);
        $oldDocuments = AiDocument::query()->where('user_id', $user->id)->olderThan($cutoff);

        $terminalStatuses = AiDocumentStatus::values(AiDocumentStatus::terminal());

        (clone $oldDocuments)
            ->whereIn('status', $terminalStatuses)
            ->with(['files', 'receivedMail'])
            ->chunkById(100, fn ($documents) => $documents->each(function (AiDocument $document) use ($deletionService): void {
                // A failing document must not block the others; it stays and is retried on the next run.
                try {
                    $deletionService->delete($document);
                } catch (Throwable $e) {
                    report($e);
                }
            }));

        $unprocessedCount = (clone $oldDocuments)
            ->whereNotIn('status', $terminalStatuses)
            ->count();

        if ($unprocessedCount > 0) {
            Mail::to($user->email)
                ->locale($user->language)
                ->send(new AiDocumentsAwaitingAction($user, $unprocessedCount, $retentionDays, $cutoff));
        }
    }
}
