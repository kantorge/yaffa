<?php

namespace App\Mail;

use App\Models\AiDocument;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The raw error is not put in the mail: provider messages can quote the document. It is only used to tell
 * the person which kind of problem it was, and so what to do; the full message stays in the log.
 */
class AiDocumentProcessingFailed extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public AiDocument $document,
        public string $errorMessage,
        public string $exceptionClass,
        public int $errorCode,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(config('mail.from.address'), config('mail.from.name')),
            subject: __('mail.ai_document_processing_failed.subject'),
        );
    }

    public function content(): Content
    {
        $reason = $this->reason();

        return new Content(
            markdown: 'emails.ai-document-processing-failed',
            with: [
                'document' => $this->document,
                'reason' => $reason,
                'reasonKey' => "mail.ai_document_processing_failed.reasons.{$reason}",
            ],
        );
    }

    /**
     * credentials, limit or other. Same patterns AiProcessingJob uses to stop retrying.
     */
    private function reason(): string
    {
        $message = mb_strtolower($this->errorMessage);

        return match (true) {
            (bool) preg_match('/invalid.*api.*key|unauthorized|authentication.*failed|no.*ai.*provider/', $message) => 'credentials',
            (bool) preg_match('/quota.*exceeded|rate.*limit/', $message) => 'limit',
            default => 'other',
        };
    }
}
