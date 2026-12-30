<?php

namespace App\Listeners;

use App\Events\DocumentImported;
use App\Events\EmailReceived;
use App\Models\AiDocument;
use App\Models\AiDocumentFile;
use App\Support\SourceTextFormatter;
use Exception;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class CreateAiDocumentFromSource implements ShouldQueue
{
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /**
     * Handle EmailReceived event
     *
     * A failure is thrown, so that the queue retries it. Nothing is left behind by a failed attempt.
     */
    public function handleEmailReceived(EmailReceived $event): void
    {
        $receivedMail = $event->receivedMail;
        $user = $receivedMail->user;
        $directory = null;

        try {
            $document = DB::transaction(function () use ($receivedMail, $user, &$directory): AiDocument {
                /** @var AiDocument $document */
                $document = $user->aiDocuments()->create([
                    'source_type' => 'received_email',
                    'status' => 'ready_for_processing',
                    'received_mail_id' => $receivedMail->id,
                ]);

                // Store email content as text file
                $emailContent = $this->formatEmailContent($receivedMail);
                $filename = 'email_' . now()->timestamp . '.txt';
                $directory = "ai_documents/{$user->id}/{$document->id}";
                $path = "{$directory}/{$filename}";

                if (! Storage::disk('local')->put($path, $emailContent)) {
                    throw new RuntimeException("Failed to store the content of received email {$receivedMail->id}.");
                }

                AiDocumentFile::create([
                    'ai_document_id' => $document->id,
                    'file_path' => $path,
                    'file_name' => $filename,
                    'file_type' => 'txt',
                ]);

                $document->update(['content_hash' => AiDocument::hashFiles([hash('sha256', $emailContent)])]);

                return $document;
            });
        } catch (Throwable $e) {
            if ($directory !== null) {
                Storage::disk('local')->deleteDirectory($directory);
            }

            throw $e;
        }

        Log::info("Created AI document {$document->id} from received email {$receivedMail->id}");
    }

    /**
     * Handle DocumentImported event
     */
    public function handleDocumentImported(DocumentImported $event): void
    {
        try {
            $importedDocument = $event->aiDocument;

            /** @var AiDocument $importedDocument */

            // Document already created with AI document status
            Log::info("AI document {$importedDocument->id} created from Google Drive import");
        } catch (Exception $e) {
            Log::error("Failed to handle document imported event: {$e->getMessage()}");
        }
    }

    /**
     * Format email content for AI processing
     */
    private function formatEmailContent($receivedMail): string
    {
        // Prefer HTML over text, but clean it up
        $content = $receivedMail->html
            ? $this->cleanHtmlContent($receivedMail->html)
            : ($receivedMail->text ?? '');

        return SourceTextFormatter::format(
            $receivedMail->subject,
            $receivedMail->from ?? 'Unknown',
            $receivedMail->created_at,
            $content
        );
    }

    /**
     * Clean HTML content for processing
     */
    private function cleanHtmlContent(string $html): string
    {
        // Remove style attributes and style tags
        $html = preg_replace('/\s*style\s*=\s*["\'].*?["\']/i', '', $html);
        $html = preg_replace('/<style[^>]*>.*?<\/style>/is', '', $html);

        // Remove script tags
        $html = preg_replace('/<script[^>]*>.*?<\/script>/is', '', $html);

        // Remove SVG elements
        $html = preg_replace('/<svg[^>]*>.*?<\/svg>/is', '', $html);

        // Remove base64 data URIs (images, etc.)
        $html = preg_replace('/data:image\/[^;]*;base64,[A-Za-z0-9+\/=]+/i', '', $html);

        // Remove img tags but keep src references as text
        $html = preg_replace('/<img[^>]*src=["\'](.*?)["\'][^>]*>/i', 'Image: $1', $html);

        // Convert common HTML entities to plain text
        $html = html_entity_decode($html, ENT_QUOTES, 'UTF-8');

        // Remove remaining HTML tags but keep content
        $html = strip_tags($html);

        // Clean up multiple spaces and newlines
        $html = preg_replace('/\s+/', ' ', $html);

        return mb_trim($html);
    }

}
