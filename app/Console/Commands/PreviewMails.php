<?php

namespace App\Console\Commands;

use App\Mail\AiDocumentDismissedNonFinancial;
use App\Mail\AiDocumentProcessed;
use App\Mail\AiDocumentProcessingFailed;
use App\Mail\AiDocumentsAwaitingAction;
use App\Models\AiDocument;
use App\Models\GoogleDriveConfig;
use App\Models\User;
use App\Notifications\GoogleDriveImportFailed;
use App\Notifications\GoogleDriveImportSuccess;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Mail\Mailable;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Development only: the sample data comes from the factories and is rolled back, so links to a document do not work.
 */
#[Signature('app:mail:preview {language=en : Language of the mails, e.g. en, es, fr, hu, pl}')]
#[Description('Send every AI document and Google Drive import mail to the local MailHog with sample data')]
class PreviewMails extends Command
{
    public function handle(): int
    {
        // MAIL_URL overrides the transport and the host, so check what the mailer ends up with
        $mailer = (new ConfigurationUrlParser())->parseConfiguration(config('mail.mailers.smtp'));

        if (! app()->isLocal()
            || config('mail.default') !== 'smtp'
            || ($mailer['driver'] ?? $mailer['transport']) !== 'smtp'
            || $mailer['host'] !== 'mailhog') {
            $this->error('This command only runs in a local environment that sends its mails to MailHog.');

            return self::FAILURE;
        }

        $language = $this->argument('language');

        if (! array_key_exists($language, config('app.available_languages'))) {
            $this->error("Unknown language: {$language}");

            return self::FAILURE;
        }

        // Laravel checks only the HTML version of an edited mail view for staleness, and keeps sending the old text one
        foreach (File::allFiles(resource_path('views/emails')) as $view) {
            Blade::compile($view->getPathname());
        }

        DB::beginTransaction();

        try {
            $this->sendAll($language);
        } finally {
            DB::rollBack();
        }

        $this->info('Sent. Open the MailHog dashboard, by default at http://localhost:8025');

        return self::SUCCESS;
    }

    private function sendAll(string $language): void
    {
        /** @var User $user */
        $user = User::factory()->create(['name' => 'Preview', 'email' => 'preview@example.com', 'language' => $language]);

        $document = function (string $status, string $source, ?string $kind, array $draft = []) use ($user): AiDocument {
            /** @var AiDocument $document */
            $document = AiDocument::factory()->for($user)->create([
                'status' => $status,
                'source_type' => $source,
                'document_kind' => $kind,
                'processed_transaction_data' => $draft,
            ]);

            return $document;
        };
        $send = fn (Mailable $mail) => Mail::to($user->email)->locale($language)->send($mail);

        $send(new AiDocumentDismissedNonFinancial($document('dismissed', 'mobile_notification', 'other_non_financial')));

        // One mail per review reason; from the second one on, the number of waiting documents is shown too
        foreach (['payee', 'account', 'amount', 'history', 'policy', 'duplicates', 'extraction'] as $gate) {
            $send(new AiDocumentProcessed($document('ready_for_review', 'mobile_notification', 'bank_notification', [
                'raw' => ['transaction_type' => 'deposit'],
                'auto_record' => ['failed_gate' => $gate],
            ])));
        }

        $send(new AiDocumentProcessed($document('auto_recorded', 'mobile_scan', 'receipt', ['raw' => ['transaction_type' => 'withdrawal']])));

        // One mail per failure category: credentials, limit, other
        $failed = $document('processing_failed', 'manual_upload', null);
        foreach (['Unauthorized', 'Rate limit reached', 'Invalid JSON'] as $error) {
            $send(new AiDocumentProcessingFailed($failed, $error, RuntimeException::class, 0));
        }

        $send(new AiDocumentsAwaitingAction($user, 4, 30, now()->subDays(30)));

        /** @var GoogleDriveConfig $config */
        $config = GoogleDriveConfig::factory()->for($user)->create(['enabled' => true, 'error_count' => 2]);
        $stats = [
            'imported' => 3,
            'skipped_existing' => 5,
            'skipped_unsupported' => 0,
            'skipped_too_large' => 1,
            'failed_downloads' => 0,
            'cleanup_failures' => 1,
        ];
        $user->notify(new GoogleDriveImportSuccess($config, $stats));
        $user->notify(new GoogleDriveImportSuccess($config, $stats, aiEnabled: false));
        $user->notify(new GoogleDriveImportFailed($config, 'sample error'));
        $user->notify(new GoogleDriveImportFailed($config, 'sample error', isManual: true));
        $config->enabled = false;
        $user->notify(new GoogleDriveImportFailed($config, 'sample error'));
    }
}
