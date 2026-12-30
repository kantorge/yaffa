<?php

namespace App\Mail;

use App\Enums\AiDocumentStatus;
use App\Models\AiDocument;
use App\Models\TransactionOrigin;
use Illuminate\Bus\Queueable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Lang;

/**
 * Sent when a document is ready for review or was recorded automatically. Deliberately carries no amount,
 * payee or account: only what kind of document it was, why it needs the person, and where to act on it.
 */
class AiDocumentProcessed extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public AiDocument $document)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(config('mail.from.address'), config('mail.from.name')),
            subject: $this->isAutoRecorded()
                ? __('mail.ai_document_processed.subject_auto_recorded')
                : __('mail.ai_document_processed.subject'),
        );
    }

    public function content(): Content
    {
        $draft = $this->document->processed_transaction_data ?? [];
        $autoRecorded = $this->isAutoRecorded();
        // One query, so the total and the start date of the link describe the same documents
        $waiting = $this->waiting($autoRecorded)->toBase()->selectRaw('count(*) as total, min(created_at) as oldest')->first();

        return new Content(
            markdown: 'emails.ai-document-processed',
            with: [
                'document' => $this->document,
                'autoRecorded' => $autoRecorded,
                'transactionType' => $draft['transaction_type'] ?? $draft['raw']['transaction_type'] ?? null,
                'reviewReason' => $autoRecorded ? null : $this->reviewReason(),
                'waitingCount' => (int) $waiting->total,
                // The list shows the last 90 days by default, which could hide some of the counted documents
                'waitingUrl' => route('ai-documents.index', [
                    ...($autoRecorded ? ['review' => 'auto-recorded'] : ['status' => AiDocumentStatus::ReadyForReview->value]),
                    'date_from' => Carbon::parse($waiting->oldest ?? $this->document->created_at)->toDateString(),
                ]),
            ],
        );
    }

    private function isAutoRecorded(): bool
    {
        return $this->document->status === AiDocumentStatus::AutoRecorded->value;
    }

    /**
     * Translation key of why the document was not recorded automatically. Built from the failed gate's code,
     * never from its reason text, which names the payee.
     */
    private function reviewReason(): ?string
    {
        $reason = $this->document->origins()->where('relation', TransactionOrigin::RELATION_CONFLICTS_WITH)->exists()
            ? 'conflict'
            : ($this->document->processed_transaction_data['auto_record']['failed_gate'] ?? null);

        $key = "mail.ai_document_processed.review_reasons.{$reason}";

        return $reason !== null && Lang::has($key) ? $key : null;
    }

    /**
     * Documents waiting for the same action as this one, this one included.
     *
     * @return Builder<AiDocument>
     */
    private function waiting(bool $autoRecorded): Builder
    {
        $query = AiDocument::where('user_id', $this->document->user_id);

        return $autoRecorded
            ? $query->where('status', AiDocumentStatus::AutoRecorded->value)
                ->whereHas('origins', fn ($origins) => $origins->where('relation', TransactionOrigin::RELATION_CREATED)->whereNull('reviewed_at'))
            : $query->where('status', AiDocumentStatus::ReadyForReview->value);
    }
}
