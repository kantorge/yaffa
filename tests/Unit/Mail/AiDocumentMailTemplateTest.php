<?php

namespace Tests\Unit\Mail;

use App\Mail\AiDocumentDismissedNonFinancial;
use App\Mail\AiDocumentProcessed;
use App\Mail\AiDocumentProcessingFailed;
use App\Models\AiDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class AiDocumentMailTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_processed_email_explains_why_review_is_needed_without_leaking_details(): void
    {
        /** @var AiDocument $document */
        $document = AiDocument::factory()->create([
            'status' => 'ready_for_review',
            'source_type' => 'manual_upload',
            'document_kind' => 'receipt',
            'processed_at' => now(),
            'processed_transaction_data' => [
                'date' => '2026-02-25',
                'raw' => [
                    'transaction_type' => 'withdrawal',
                    'amount' => '12.50',
                    'currency' => 'USD',
                    'payee' => 'Coffee Shop',
                ],
                'auto_record' => ['failed_gate' => 'payee', 'reason' => 'Payee: no payee matched "Coffee Shop".'],
            ],
        ]);

        $mailable = new AiDocumentProcessed($document);

        $mailable->assertHasSubject('A document is waiting for your review');
        $mailable->assertSeeInHtml('Receipt');
        $mailable->assertSeeInHtml('Withdrawal');
        $mailable->assertSeeInHtml('The payee could not be matched to one of your payees.');
        $mailable->assertSeeInHtml(route('ai-documents.show', $document->id));
        $mailable->assertDontSeeInHtml('12.50');
        $mailable->assertDontSeeInHtml('Coffee Shop');
        $mailable->assertDontSeeInHtml('Document ID');
        // Only one document is waiting, so no list link
        $mailable->assertDontSeeInHtml('Open the list');
    }

    public function test_processed_email_links_the_list_when_more_documents_wait(): void
    {
        /** @var AiDocument $document */
        $document = AiDocument::factory()->create(['status' => 'ready_for_review', 'source_type' => 'mobile_scan']);
        // Older than the 90 days the list shows by default, so the link has to widen the range
        $oldest = AiDocument::factory()->create(['status' => 'ready_for_review', 'user_id' => $document->user_id, 'created_at' => now()->subDays(200)]);

        $mailable = new AiDocumentProcessed($document);

        $mailable->assertSeeInHtml('Mobile scan');
        $mailable->assertSeeInHtml('You have 2 documents waiting for review in total.');
        $mailable->assertSeeInHtml(route('ai-documents.index', ['status' => 'ready_for_review', 'date_from' => $oldest->created_at->toDateString()]));
    }

    public function test_auto_recorded_email_asks_to_check_the_transaction(): void
    {
        /** @var AiDocument $document */
        $document = AiDocument::factory()->create(['status' => 'auto_recorded', 'source_type' => 'received_email']);

        $mailable = new AiDocumentProcessed($document);

        $mailable->assertHasSubject('A transaction was recorded for you to check');
        $mailable->assertSeeInHtml('Check the transaction');
        $mailable->assertDontSeeInHtml('Why it needs you');
    }

    public function test_dismissed_email_labels_every_source(): void
    {
        /** @var AiDocument $document */
        $document = AiDocument::factory()->create(['status' => 'dismissed', 'source_type' => 'mobile_notification', 'document_kind' => 'other_non_financial']);

        $mailable = new AiDocumentDismissedNonFinancial($document);

        $mailable->assertSeeInHtml('Mobile notification');
        $mailable->assertDontSeeInHtml('source_types');
        $mailable->assertSeeInHtml(route('ai-documents.show', $document->id));
    }

    public function test_failed_email_turns_the_error_into_a_next_step_without_quoting_it(): void
    {
        /** @var AiDocument $document */
        $document = AiDocument::factory()->create(['status' => 'processing_failed', 'source_type' => 'received_email']);

        $credentials = new AiDocumentProcessingFailed($document, 'HTTP 401 Unauthorized: invalid API key sk-123', RuntimeException::class, 401);
        $credentials->assertSeeInHtml('The AI provider rejected the request.');
        $credentials->assertSeeInHtml(route('user.ai-settings'));
        $credentials->assertDontSeeInHtml('sk-123');

        $other = new AiDocumentProcessingFailed($document, 'Invalid JSON: {"payee":"Coffee Shop"}', RuntimeException::class, 0);
        $other->assertSeeInHtml('The document could not be read');
        $other->assertSeeInHtml(route('ai-documents.show', $document->id));
        $other->assertDontSeeInHtml('Coffee Shop');
        $other->assertDontSeeInHtml(route('user.ai-settings'));
    }

    public function test_email_renders_in_the_requested_locale(): void
    {
        /** @var AiDocument $document */
        $document = AiDocument::factory()->create(['status' => 'ready_for_review', 'source_type' => 'mobile_notification']);

        $mailable = (new AiDocumentProcessed($document))->locale('hu');

        $mailable->assertHasSubject('Egy dokumentum ellenőrzésre vár');
        $mailable->assertSeeInHtml('Mobilértesítés');
    }
}
