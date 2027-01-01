<?php

namespace App\Services;

use App\Models\AiDocument;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Deletes an AI document with its stored files and received email. The only code that may delete files by a
 * stored `ai_document_files.file_path`.
 */
class AiDocumentDeletionService
{
    /**
     * Files whose path is not safe are left in place. If a file can't be deleted, the rows are kept.
     *
     * @throws RuntimeException
     */
    public function delete(AiDocument $document): void
    {
        $disk = Storage::disk('local');
        $filePaths = $document->files->pluck('file_path')
            ->filter(fn ($path) => $this->isOwnedPath($disk, $document->user_id, (string) $path))
            ->all();

        DB::transaction(function () use ($document, $disk, $filePaths): void {
            // Cascades to ai_document_files; a linked transaction only loses its reference, and its origin
            // records are cleaned up by the model (see AiDocument::booted()).
            $document->delete();
            $document->receivedMail?->delete();

            // Throwing here rolls the deletion back, so the deletion can be tried again.
            if ($filePaths !== [] && ! $disk->delete($filePaths)) {
                throw new RuntimeException("Failed to delete the files of AI document {$document->id}.");
            }
        });

        foreach (array_unique(array_map(dirname(...), $filePaths)) as $directory) {
            // Only the per-document directory (ai_documents/{user}/{id or uuid}), never a parent of it.
            if (dirname($directory) === "ai_documents/{$document->user_id}" && $disk->allFiles($directory) === []) {
                $disk->deleteDirectory($directory);
            }
        }
    }

    /**
     * Whether a persisted path is safe to delete: inside the user's own ai_documents directory,
     * free of traversal segments, and not resolving elsewhere through a symlink.
     */
    private function isOwnedPath(FilesystemAdapter $disk, int $userId, string $path): bool
    {
        $root = "ai_documents/{$userId}";

        if (! str_starts_with($path, "{$root}/") || preg_match('#(^|/)\.\.?(/|$)|[\\\\\0]#', $path) === 1) {
            return false;
        }

        // A path that doesn't resolve has nothing to delete (or is a dangling link, which is harmless to unlink).
        $real = realpath($disk->path($path));
        $realRoot = realpath($disk->path($root));

        return $real === false || ($realRoot !== false && str_starts_with($real, $realRoot . DIRECTORY_SEPARATOR));
    }
}
