<?php

namespace App\Services;

use App\Enums\AiDocumentStatus;
use App\Enums\AiTask;
use App\Enums\SameEventOutcome;
use App\Enums\TransactionType as TransactionTypeEnum;
use App\Exceptions\AiResponseParseException;
use App\Exceptions\InvalidAiResponseSchemaException;
use App\Exceptions\OcrUnavailableException;
use App\Models\AiDocument;
use App\Models\AiProviderConfig;
use App\Models\AccountEntity;
use App\Models\CategoryLearning;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\TransactionOrigin;
use App\Models\User;
use App\Services\AutoRecord\AutoRecorder;
use App\Services\AutoRecord\GateEvaluator;
use App\Services\AutoRecord\GateResult;
use Exception;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProcessDocumentService
{
    public const SIMILARITY_THRESHOLD_TO_ACCEPT_MATCH = 0.95;

    private AiUserSettingsResolver $aiUserSettingsResolver;

    private AiStepGateway $aiStepGateway;

    private ProcessingHistoryRecorder $processingHistoryRecorder;

    private SameEventClassifier $sameEventClassifier;

    private GateEvaluator $gateEvaluator;

    private AutoRecorder $autoRecorder;

    private AiHintService $aiHintService;

    private AiTaskProviderResolver $aiTaskProviderResolver;

    public function __construct(
        private TextExtractionService $textExtractor,
        private CategoryLearningService $categoryLearningService,
        private PayeeCategoryStatsService $payeeCategoryStatsService,
        private AiExtractionSchemaValidator $aiExtractionSchemaValidator,
        private AiPromptBuilder $aiPromptBuilder,
        ?AiUserSettingsResolver $aiUserSettingsResolver = null,
        ?AiStepGateway $aiStepGateway = null,
        ?ProcessingHistoryRecorder $processingHistoryRecorder = null,
        ?SameEventClassifier $sameEventClassifier = null,
        ?GateEvaluator $gateEvaluator = null,
        ?AutoRecorder $autoRecorder = null,
        ?AiHintService $aiHintService = null,
        ?AiTaskProviderResolver $aiTaskProviderResolver = null,
    ) {
        $this->aiUserSettingsResolver = $aiUserSettingsResolver ?? app(AiUserSettingsResolver::class);
        $this->processingHistoryRecorder = $processingHistoryRecorder ?? app(ProcessingHistoryRecorder::class);
        $this->aiStepGateway = $aiStepGateway ?? app(AiStepGateway::class);
        $this->sameEventClassifier = $sameEventClassifier ?? app(SameEventClassifier::class);
        $this->gateEvaluator = $gateEvaluator ?? app(GateEvaluator::class);
        $this->autoRecorder = $autoRecorder ?? app(AutoRecorder::class);
        $this->aiHintService = $aiHintService ?? app(AiHintService::class);
        $this->aiTaskProviderResolver = $aiTaskProviderResolver ?? app(AiTaskProviderResolver::class);
    }

    /**
     * Process a document and extract transaction data
     *
     * @throws Exception
     */
    public function process(AiDocument $document): array
    {
        try {
            $user = $document->user;
            $extractionConfig = $this->availableProviderFor($user, AiTask::DocumentExtraction);
            $matchingConfig = $this->availableProviderFor($user, AiTask::RecordMatching);
            $categoryConfig = $this->availableProviderFor($user, AiTask::CategoryMatching);

            $resolvedSettings = $this->resolveAiUserSettings($user);
            $autoAcceptThreshold = (float) ($resolvedSettings['match_auto_accept_threshold'] ?? self::SIMILARITY_THRESHOLD_TO_ACCEPT_MATCH);

            // Update status to processing
            $document->transitionTo(AiDocumentStatus::Processing);

            // Step 1: Extract text from all files
            $extractedText = $this->extractTextFromFiles($document, $resolvedSettings);

            if (empty($extractedText)) {
                throw new Exception('No text could be extracted from document files');
            }

            // The same hints go to every step, selected once against the text of the document
            $context = [
                'document_language' => data_get($resolvedSettings, 'generic_document_language'),
                'note' => $document->note,
                'hints' => $this->aiHintService->hintsForText($user, $extractedText),
            ];

            // Step 2: Extract core transaction data
            $rawData = $this->extractTransactionData($extractionConfig, $document, $extractedText, $context);

            Log::debug('AI extracted raw transaction data', ['raw_data' => $rawData]);

            // Step 3: Determine transaction type
            $transactionType = Str::lower($rawData['transaction_type'] ?? 'withdrawal');

            // AiPromptBuilder decides which of these a step receives
            $context = [...$rawData, ...$context, 'transaction_type' => $transactionType];

            // Step 4: Match assets based on transaction type
            $accountId = null;
            $accountFromId = null;
            $accountToId = null;
            $investmentId = null;
            $matchedPayeeId = null;
            $cardDigits = AssetMatchingService::cardDigits($rawData['card_last_digits'] ?? null, $rawData['account'] ?? null);

            if (in_array($transactionType, TransactionTypeEnum::investmentTypeValues())) {
                // Investment transaction: match account and investment
                if (!empty($rawData['account'])) {
                    $accountId = $this->matchAccount($matchingConfig, $document, $user, $context, $rawData['account']);
                }
                if (!empty($rawData['investment'])) {
                    $investmentId = $this->matchInvestment($matchingConfig, $document, $user, $context, $rawData['investment'], $autoAcceptThreshold);
                }
            } elseif ($transactionType === 'transfer') {
                // Transfer: match two accounts
                if (!empty($rawData['account_from'])) {
                    $accountFromId = $this->matchAccount($matchingConfig, $document, $user, $context, $rawData['account_from']);
                }
                if (!empty($rawData['account_to'])) {
                    $accountToId = $this->matchAccount($matchingConfig, $document, $user, $context, $rawData['account_to']);
                }
            } elseif ($transactionType === 'withdrawal') {
                // Withdrawal: match account (from) and payee (to)
                if (!empty($rawData['account']) || $cardDigits !== null) {
                    $accountFromId = $this->matchAccount($matchingConfig, $document, $user, $context, (string) ($rawData['account'] ?? ''), $cardDigits);
                }
                if (!empty($rawData['payee'])) {
                    $accountToId = $this->matchPayee($matchingConfig, $document, $user, $context, $rawData['payee']);
                    $matchedPayeeId = $accountToId;
                }
            } elseif ($transactionType === 'deposit') {
                // Deposit: match payee (from) and account (to)
                if (!empty($rawData['payee'])) {
                    $accountFromId = $this->matchPayee($matchingConfig, $document, $user, $context, $rawData['payee']);
                    $matchedPayeeId = $accountFromId;
                }
                if (!empty($rawData['account']) || $cardDigits !== null) {
                    $accountToId = $this->matchAccount($matchingConfig, $document, $user, $context, (string) ($rawData['account'] ?? ''), $cardDigits);
                }
            }

            $payeeCategoryShortcutItem = $this->resolvePayeeCategoryShortcutItem(
                $user,
                $transactionType,
                $matchedPayeeId,
                $rawData,
                $document,
            );

            // Step 4: Build final transaction data structure
            $transactionData = $this->buildTransactionData(
                $rawData,
                $transactionType,
                $accountId,
                $accountFromId,
                $accountToId,
                $investmentId,
                $payeeCategoryShortcutItem,
                $user,
                $categoryConfig,
                $document,
                $context,
            );

            // Step 5: Store processed data and update document
            $document->processed_transaction_data = $transactionData;
            $document->processed_at = now();
            $document->document_kind = $this->documentKind($rawData);

            $this->decideOutcome($document);

            Log::info("Document {$document->id} processed successfully, status {$document->status}");

            return [
                'success' => true,
                'transaction_data' => $transactionData,
            ];
        } catch (Exception $e) {
            Log::error("Document {$document->id} processing failed: {$e->getMessage()}");

            $document->transitionTo(AiDocumentStatus::ProcessingFailed);

            throw $e;
        }
    }

    /**
     * @throws Exception
     */
    private function availableProviderFor(User $user, AiTask $task): AiProviderConfig
    {
        $config = $this->aiTaskProviderResolver->providerFor($user, $task);

        if (! $config) {
            throw new Exception('No AI provider configured for user');
        }

        if (! $config->isModelAvailable()) {
            throw new Exception($config->unavailableModelMessage());
        }

        return $config;
    }

    /**
     * Decide what happens to the freshly processed document: it is closed when it repeats a document or a
     * recorded purchase, merged into the notification it completes, recorded automatically when every gate
     * passes, and waits for review otherwise. Runs under a per-user lock, so two documents of the same
     * purchase that finish processing in parallel cannot both miss each other.
     */
    private function decideOutcome(AiDocument $document): void
    {
        Cache::lock("ai-decide:{$document->user_id}", 60)->block(30, function () use ($document): void {
            // Clearly not about money (2FA codes, newsletters): nothing to record, match or review
            if ($document->isNonFinancial()) {
                $document->dismiss('non_financial');

                return;
            }

            $result = $this->sameEventClassifier->classify($document);

            DB::transaction(function () use ($document, $result): void {
                match ($result->outcome) {
                    // The same content again: closed silently, nothing to link it to
                    SameEventOutcome::ExactRepeat => $document->transitionTo(AiDocumentStatus::Duplicate),
                    SameEventOutcome::SameEventTransaction => $this->closeOrFlagConflict($document, $result->transaction),
                    SameEventOutcome::SameEventDocument => $document->isItemized() && $result->document->status === AiDocumentStatus::AwaitingItemization->value
                        ? $this->mergeIntoHeldDocument($document, $result->document, $this->sameEventClassifier->heldSameEventDocuments($document, $result->document))
                        : $document->transitionTo(AiDocumentStatus::ReadyForReview),
                    SameEventOutcome::None => $this->runGates($document),
                    default => $document->transitionTo(AiDocumentStatus::ReadyForReview),
                };
            });
        });
    }

    /**
     * Run the auto-record gates: record, hold for the receipt, or send to review with the reason.
     */
    private function runGates(AiDocument $document): ?Transaction
    {
        $gates = $this->gateEvaluator->evaluate($document);

        if ($gates->passed) {
            return $this->autoRecorder->record($document, $gates);
        }

        $this->saveGateFailure($document, $gates);
        $document->transitionTo($gates->hold ? AiDocumentStatus::AwaitingItemization : AiDocumentStatus::ReadyForReview);

        return null;
    }

    /**
     * Keep the failed gate and its reason in the draft for the document viewer. A switched-off feature is not
     * a failure worth showing on every document.
     */
    private function saveGateFailure(AiDocument $document, GateResult $gates): void
    {
        if ($gates->failedGate === GateEvaluator::GATE_SWITCH) {
            return;
        }

        $autoRecord = ['failed_gate' => $gates->failedGate, 'reason' => $gates->reason()];

        if ($gates->context !== []) {
            $autoRecord['context'] = $gates->context;
        }

        if ($gates->hold) {
            $days = (int) $this->aiUserSettingsResolver->resolveForUser($document->user)['itemization_timeout_days'];
            $autoRecord['hold_until'] = now()->addDays($days)->toDateString();
        }

        $document->processed_transaction_data = ($document->processed_transaction_data ?? []) + ['auto_record' => $autoRecord];
    }

    /**
     * An itemized receipt for a notification that waits for it: the receipt takes over as the main document
     * with the notification's account, card ending, time and bank reference, and the notification is closed.
     * The gates then run on the merged draft; the notification is linked to the transaction when one is created.
     */
    private function mergeIntoHeldDocument(AiDocument $receipt, AiDocument $held, Collection $allHeld): void
    {
        $draft = $receipt->processed_transaction_data;
        $heldDraft = $held->processed_transaction_data ?? [];

        $accountKey = ($draft['transaction_type'] ?? null) === 'withdrawal' ? 'account_from_id' : 'account_to_id';
        if (! empty($heldDraft['config'][$accountKey])) {
            $draft['config'][$accountKey] = $heldDraft['config'][$accountKey];
        }

        foreach (['account', 'card_last_digits', 'transaction_time', 'bank_reference'] as $key) {
            if (! empty($heldDraft['raw'][$key])) {
                $draft['raw'][$key] = $heldDraft['raw'][$key];
            }
        }

        $receipt->processed_transaction_data = $draft;
        // Other notifications of the same purchase waiting for this receipt are closed with it
        $allHeld = $allHeld->reject(fn (AiDocument $other) => $other->id === $held->id)->prepend($held);
        $allHeld->each(fn (AiDocument $other) => $other->transitionTo(AiDocumentStatus::Duplicate));

        $transaction = $this->runGates($receipt);

        if ($transaction !== null) {
            $allHeld->each(fn (AiDocument $other) => $this->recordDuplicateOrigin($other, $transaction, 'The receipt for this notification arrived and was recorded.'));
        }
    }

    /**
     * A same-event match with a committed transaction closes the document, unless it is an itemized document
     * whose items contradict an automatically recorded transaction: then the person decides, and the
     * transaction stays untouched.
     */
    private function closeOrFlagConflict(AiDocument $document, Transaction $transaction): void
    {
        $autoRecorded = $transaction->origins()->where('relation', TransactionOrigin::RELATION_CREATED)->exists();

        if ($autoRecorded && $document->isItemized() && $this->itemsConflict($document, $transaction)) {
            $this->recordDuplicateOrigin(
                $document,
                $transaction,
                'The items of this document differ from the automatically recorded transaction.',
                TransactionOrigin::RELATION_CONFLICTS_WITH,
            );
            $document->transitionTo(AiDocumentStatus::ReadyForReview);

            return;
        }

        $this->recordDuplicateOrigin($document, $transaction, 'Same purchase as an already recorded transaction (same amount, payee and date window).');
        $document->transitionTo(AiDocumentStatus::Duplicate);
    }

    private function recordDuplicateOrigin(AiDocument $document, Transaction $transaction, string $reason, string $relation = TransactionOrigin::RELATION_DUPLICATE_OF): void
    {
        TransactionOrigin::record($document->user, $transaction, $relation, $document, $reason);
    }

    /**
     * Whether the document's items disagree with the transaction's: another number of items, another amount,
     * or (where the document knows it) another category.
     */
    private function itemsConflict(AiDocument $document, Transaction $transaction): bool
    {
        $draft = app(TransactionDraftService::class)->normalize($document->processed_transaction_data, $document->user)['draft'];

        $documentItems = collect($draft['transaction_items'] ?? [])
            ->map(fn (array $item) => [
                'amount' => BigDecimal::of($item['amount'] ?? '0'),
                'category' => ($item['match_type'] ?? null) === 'exact' ? ($item['recommended_category_id'] ?? null) : ($item['category_id'] ?? null),
            ])
            ->sortBy(fn (array $item) => (string) $item['amount'])
            ->values();

        $transactionItems = $transaction->transactionItems
            ->map(fn (TransactionItem $item) => ['amount' => $item->amount->getAmount(), 'category' => $item->category_id])
            ->sortBy(fn (array $item) => (string) $item['amount'])
            ->values();

        if ($documentItems->count() !== $transactionItems->count()) {
            return true;
        }

        return $documentItems->contains(fn (array $item, int $index) => ! $item['amount']->isEqualTo($transactionItems[$index]['amount'])
            || ($item['category'] !== null && (int) $item['category'] !== (int) $transactionItems[$index]['category']));
    }

    /**
     * @param  array<string, mixed>  $rawData
     */
    private function documentKind(array $rawData): string
    {
        $kind = $rawData['document_kind'] ?? null;

        return in_array($kind, AiExtractionSchemaValidator::DOCUMENT_KINDS, true) ? $kind : 'other';
    }

    /**
     * Extract text from all files in the document
     *
     * @param  array<string, mixed>  $aiUserSettings
     */
    private function extractTextFromFiles(AiDocument $document, array $aiUserSettings): string
    {
        $ocrChoice = $this->aiTaskProviderResolver->ocrChoice($document->user);
        $texts = [];

        foreach ($document->aiDocumentFiles as $file) {
            try {
                $text = $this->textExtractor->extractFromFile(
                    filePath: $file->file_path,
                    fileType: $file->file_type,
                    visionConfig: $ocrChoice['provider'],
                    aiUserSettings: $aiUserSettings,
                    allowTesseract: $ocrChoice['allowTesseract'],
                );

                if ($text) {
                    $texts[] = $text;
                }
            } catch (OcrUnavailableException $e) {
                Log::warning("OCR unavailable for {$file->file_path}: {$e->getMessage()}");
                throw $e;
            } catch (Exception $e) {
                Log::warning("Failed to extract text from file {$file->file_path}: {$e->getMessage()}");
            }
        }

        return implode("\n\n---\n\n", $texts);
    }

    /**
     * Extract basic transaction data from text using AI
     *
     * @param  array<string, mixed>  $context
     */
    protected function extractTransactionData(
        AiProviderConfig $config,
        AiDocument $document,
        string $text,
        array $context = [],
    ): array {
        $prompt = $this->aiPromptBuilder->buildMainExtractionPrompt($text, $context);
        try {
            $data = $this->requestMainExtractionPayload($config, $document, $prompt);
            $data = $this->normalizeMainExtractionPayload($data);

            $this->aiExtractionSchemaValidator->validate($data);

            Log::debug('Parsed main AI response', [
                'prompt' => $prompt,
                'data' => $data
            ]);

            return $data;
        } catch (AiResponseParseException $e) {
            Log::error('Failed to parse main AI response', [
                'response' => null,
                'error' => $e->getMessage(),
            ]);

            throw InvalidAiResponseSchemaException::invalidPayloadStructure($e->getMessage(), $e);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeMainExtractionPayload(array $data): array
    {
        $transactionType = Str::lower((string) ($data['transaction_type'] ?? 'withdrawal'));

        $standardKeys = [
            'transaction_type',
            'account',
            'account_from',
            'account_to',
            'payee',
            'date',
            'amount',
            'currency',
            'transaction_items',
        ];

        $investmentKeys = [
            'transaction_type',
            'account',
            'investment',
            'date',
            'amount',
            'quantity',
            'price',
            'commission',
            'tax',
            'dividend',
            'currency',
        ];

        $keys = in_array($transactionType, TransactionTypeEnum::investmentTypeValues(), true)
            ? $investmentKeys
            : $standardKeys;

        // The optional identifying fields are a best effort of the model: an unusable value is dropped
        // rather than failing the whole extraction
        $keys = [...$keys, ...AiExtractionSchemaValidator::OPTIONAL_KEYS];
        $data = $this->sanitizeOptionalFields($data);

        $normalized = [];

        foreach ($keys as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }

            $normalized[$key] = $data[$key];
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function sanitizeOptionalFields(array $data): array
    {
        foreach (['bank_reference', 'card_last_digits'] as $key) {
            $value = $data[$key] ?? null;
            $value = is_int($value) ? (string) $value : $value;
            $data[$key] = is_string($value) && mb_trim($value) !== '' ? mb_trim($value) : null;
        }

        $kind = $data['document_kind'] ?? null;
        $data['document_kind'] = is_string($kind) && in_array(Str::lower($kind), AiExtractionSchemaValidator::DOCUMENT_KINDS, true)
            ? Str::lower($kind)
            : 'other';

        // Accept HH:MM, and cut off seconds the model may add
        $time = $data['transaction_time'] ?? null;
        $data['transaction_time'] = is_string($time) && preg_match('/^([01]\d|2[0-3]):[0-5]\d/', mb_trim($time), $matches)
            ? $matches[0]
            : null;

        return $data;
    }

    /**
     * Match account name (and card ending) to user's accounts. A certain match is taken without asking the AI,
     * and is the only kind the auto-record gates accept: see AssetMatchingService::certainMatch().
     *
     * @param  array<string, mixed>  $context
     */
    private function matchAccount(AiProviderConfig $config, AiDocument $document, User $user, array $context, string $accountName, ?string $cardDigits = null): ?int
    {
        // Create service instance with user context
        $matchingService = new AssetMatchingService($user);

        // Get similar accounts - this already limits to top N matches
        $similarAccounts = $matchingService->matchAccounts($accountName, $cardDigits);

        if (empty($similarAccounts)) {
            Log::debug('No similar accounts found', ['account_name' => $accountName]);

            $this->appendLocalProcessingHistory(
                $document,
                'account_matching',
                [
                    'account_name' => $accountName,
                    'reason' => 'No similar accounts found for matching',
                ],
                [
                    'matched_id' => null,
                ]
            );

            return null;
        }

        // If the top match is certain, return it immediately to save AI calls
        $topMatch = $matchingService->certainMatch($similarAccounts);
        if ($topMatch !== null) {
            Log::info('Certain match found for account name, skipping AI call', [
                'account_name' => $accountName,
                'account_name_in_list' => $topMatch['name'],
                'matched_id' => $topMatch['id'],
                'similarity' => $topMatch['similarity'],
            ]);

            $this->appendProcessingHistory(
                $document,
                'account_matching',
                "Local account matching used. AI call skipped because the match is certain (similarity reached the auto-accept threshold " . $matchingService->autoAcceptThreshold() . " with a clear lead). Input: \"{$accountName}\"" . ($cardDigits !== null ? ", card ending {$cardDigits}." : '.'),
                "Matched account ID {$topMatch['id']} ({$topMatch['name']}) with similarity {$topMatch['similarity']}.",
                mode: 'local',
            );

            return $topMatch['id'];
        }

        // A card ending alone, without an account text, has nothing for the AI to match
        if ($accountName === '') {
            return null;
        }

        // Format for AI prompt
        $accountsList = collect($similarAccounts)
            ->map(fn ($match) => "{$match['id']}: {$match['name']}")
            ->join("\n");

        $prompt = $this->aiPromptBuilder->buildAccountMatchingPrompt($accountsList, $accountName, $context);

        $response = $this->requestAccountMatchResult($config, $document, $prompt);

        $result = mb_trim($response);

        Log::debug('Account matching AI response', [
            'prompt' => $prompt,
            'account_list' => $accountsList,
            'result' => $result
        ]);

        return $this->listedId($result, $similarAccounts);
    }

    /**
     * Match payee name to user's payees. A certain match is taken without asking the AI, and is the only kind
     * the auto-record gates accept: see AssetMatchingService::certainMatch().
     *
     * @param  array<string, mixed>  $context
     */
    private function matchPayee(AiProviderConfig $config, AiDocument $document, User $user, array $context, string $payeeName): ?int
    {
        // Create service instance with user context
        $matchingService = new AssetMatchingService($user);

        // Get similar payees - service limits to top N matches
        $similarPayees = $matchingService->matchPayees($payeeName);

        if (empty($similarPayees)) {
            Log::debug('No similar payees found', ['payee_name' => $payeeName]);

            $this->appendLocalProcessingHistory(
                $document,
                'payee_matching',
                [
                    'payee_name' => $payeeName,
                    'reason' => 'No similar payees found for matching',
                ],
                [
                    'matched_id' => null,
                ]
            );

            return null;
        }

        // If the top match is certain, return it immediately to save AI calls
        $topMatch = $matchingService->certainMatch($similarPayees);
        if ($topMatch !== null) {
            Log::info('Certain match found for payee name, skipping AI call', [
                'payee_name' => $payeeName,
                'payee_name_in_list' => $topMatch['name'],
                'matched_id' => $topMatch['id'],
                'similarity' => $topMatch['similarity'],
            ]);

            $this->appendProcessingHistory(
                $document,
                'payee_matching',
                "Local payee matching used. AI call skipped because the match is certain (similarity reached the auto-accept threshold " . $matchingService->autoAcceptThreshold() . " with a clear lead). Input: \"{$payeeName}\".",
                "Matched payee ID {$topMatch['id']} ({$topMatch['name']}) with similarity {$topMatch['similarity']}.",
                mode: 'local',
            );

            return $topMatch['id'];
        }

        // Format for AI prompt
        $payeesList = collect($similarPayees)
            ->map(fn ($match) => "{$match['id']}: {$match['name']}")
            ->join("\n");

        $prompt = $this->aiPromptBuilder->buildPayeeMatchingPrompt($payeesList, $payeeName, $context);

        $response = $this->requestPayeeMatchResult($config, $document, $prompt);

        $result = mb_trim($response);

        Log::debug('Payee matching AI response', [
            'prompt' => $prompt,
            'payee_list' => $payeesList,
            'result' => $result
        ]);

        return $this->listedId($result, $similarPayees);
    }

    /**
     * Match investment name to user's investments
     *
     * @param  array<string, mixed>  $context
     */
    private function matchInvestment(AiProviderConfig $config, AiDocument $document, User $user, array $context, string $investmentName, float $autoAcceptThreshold): ?int
    {
        // Create service instance with user context
        $matchingService = new AssetMatchingService($user);

        // Get similar investments - this already limits to top N matches
        $similarInvestments = $matchingService->matchInvestments($investmentName);

        if (empty($similarInvestments)) {
            Log::debug('No similar investments found', ['investment_name' => $investmentName]);

            $this->appendLocalProcessingHistory(
                $document,
                'investment_matching',
                [
                    'investment_name' => $investmentName,
                    'reason' => 'No similar investments found for matching',
                ],
                [
                    'matched_id' => null,
                ]
            );

            return null;
        }

        // If the top match has high confidence, return it immediately to save AI calls
        $topMatch = reset($similarInvestments);
        if ($topMatch['similarity'] >= $autoAcceptThreshold) {
            Log::info('High confidence match found for investment name, skipping AI call', [
                'investment_name' => $investmentName,
                'investment_name_in_list' => $topMatch['name'],
                'matched_id' => $topMatch['id'],
                'similarity' => $topMatch['similarity'],
            ]);

            $this->appendLocalProcessingHistory(
                $document,
                'investment_matching',
                [
                    'investment_name' => $investmentName,
                    'path' => 'high_confidence_match',
                    'threshold' => $autoAcceptThreshold,
                ],
                [
                    'matched_id' => $topMatch['id'],
                    'matched_name' => $topMatch['name'],
                    'similarity' => $topMatch['similarity'],
                ]
            );

            return $topMatch['id'];
        }

        // Format for AI prompt
        $investmentsList = collect($similarInvestments)
            ->map(fn ($match) => "{$match['id']}: {$match['name']}")
            ->join("\n");

        $prompt = $this->aiPromptBuilder->buildInvestmentMatchingPrompt($investmentsList, $investmentName, $context);

        $response = $this->requestInvestmentMatchResult($config, $document, $prompt);

        $result = mb_trim($response);

        Log::debug('Investment matching AI response', [
            'prompt' => $prompt,
            'investment_list' => $investmentsList,
            'result' => $result
        ]);

        return $this->listedId($result, $similarInvestments);
    }

    /**
     * The ID answered by the AI, if it is one of the candidates it was given.
     *
     * @param  array<int, array{id: int, name: string, similarity: float}>  $candidates
     */
    private function listedId(string $result, array $candidates): ?int
    {
        if (! is_numeric($result)) {
            return null;
        }

        if (! in_array((int) $result, array_column($candidates, 'id'), true)) {
            Log::warning('AI returned an ID that is not in the list it was given', ['result' => $result]);

            return null;
        }

        return (int) $result;
    }

    /**
     * Build final transaction data structure
     *
     * @param  array<string, mixed>  $context
     */
    private function buildTransactionData(
        array $rawData,
        string $transactionType,
        ?int $accountId,
        ?int $accountFromId,
        ?int $accountToId,
        ?int $investmentId,
        ?array $payeeCategoryShortcutItem,
        User $user,
        AiProviderConfig $config,
        AiDocument $document,
        array $context,
    ): array {
        $isInvestment = in_array($transactionType, TransactionTypeEnum::investmentTypeValues());

        $data = [
            'schema_version' => TransactionDraftService::SCHEMA_VERSION,
            'raw' => $rawData,
            'date' => $rawData['date'] ?? now()->format('Y-m-d'),
            'config_type' => $isInvestment ? 'investment' : 'standard',
            'transaction_type' => $transactionType,
            'config' => [],
        ];

        // Build config based on transaction type
        if ($isInvestment) {
            $data['config'] = [
                'account_id' => $accountId,
                'investment_id' => $investmentId,
                'quantity' => in_array($transactionType, TransactionTypeEnum::investmentTypesWithQuantityValues()) ? $rawData['quantity'] : null,
                'price' => in_array($transactionType, TransactionTypeEnum::investmentTypesWithPriceValues()) ? $rawData['price'] : null,
                'commission' => $rawData['commission'] ?? null,
                'tax' => $rawData['tax'] ?? null,
                'dividend' => in_array($transactionType, [TransactionTypeEnum::DIVIDEND->value, TransactionTypeEnum::INTEREST_YIELD->value]) ? $rawData['amount'] : null,
            ];
        } else {
            // Will be populated later, either from AI items or single item based on amount
            $data['transaction_items'] = [];

            $amount = floatval($rawData['amount'] ?? 0);

            // Config format is the same for withdrawal, deposit, and transfer
            $data['config'] = [
                'amount_from' => $amount,
                'amount_to' => $amount,
                'account_from_id' => $accountFromId,
                'account_to_id' => $accountToId,
            ];

            if ($payeeCategoryShortcutItem !== null) {
                $data['transaction_items'] = [$payeeCategoryShortcutItem];

                return $data;
            }

        }

        // Build transaction_items array with category learning (batch AI matching)
        if (! $isInvestment && isset($rawData['transaction_items']) && is_array($rawData['transaction_items'])) {
            $data['transaction_items'] = $this->matchCategoriesForItems($rawData['transaction_items'], $user, $config, $document, $context);
        }

        return $data;
    }

    /**
     * Resolve a single category item based on payee category stats.
     *
     * If exactly one category is used by this payee in the last 6 months,
     * category matching can be skipped and the whole amount is assigned to it.
     *
     * @return array{amount: float, description: string, recommended_category_id: int, match_type: string, confidence_score: float}|null
     */
    protected function resolvePayeeCategoryShortcutItem(
        User $user,
        string $transactionType,
        ?int $payeeId,
        array $rawData,
        ?AiDocument $document = null,
    ): ?array {
        if (! in_array($transactionType, ['withdrawal', 'deposit'], true) || $payeeId === null) {
            return null;
        }

        /** @var AccountEntity|null $payee */
        $payee = $user->payees()->active()->find($payeeId);

        if (! $payee) {
            return null;
        }

        $categoryStats = $this->payeeCategoryStatsService->getCategoryStatsForPayee($user, $payee, 6);

        if ($categoryStats->count() !== 1) {
            return null;
        }

        $categoryId = (int) $categoryStats->first()['category_id'];
        $amount = floatval($rawData['amount'] ?? 0);
        $description = $this->normalizeTransactionItemDescription(
            $rawData['transaction_items'][0]['description'] ?? ($rawData['payee'] ?? '')
        );

        Log::info('Single-category payee shortcut applied', [
            'user_id' => $user->id,
            'payee_id' => $payee->id,
            'category_id' => $categoryId,
            'transaction_type' => $transactionType,
        ]);

        if ($document !== null) {
            $this->appendLocalProcessingHistory(
                $document,
                'category_batch_matching',
                [
                    'path' => 'single_payee_category_shortcut',
                    'payee_id' => $payee->id,
                    'payee_name' => $payee->name,
                    'transaction_type' => $transactionType,
                    'description' => (string) $description,
                ],
                [
                    'recommended_category_id' => $categoryId,
                    'match_type' => 'exact',
                    'confidence_score' => 1.0,
                ]
            );
        }

        return [
            'amount' => $amount,
            'description' => (string) $description,
            'recommended_category_id' => $categoryId,
            'match_type' => 'exact',
            'confidence_score' => 1.0,
        ];
    }

    /**
     * Check for exact category match in learning data (local only)
     *
     * @return array{recommended_category_id: int, match_type: string, confidence_score: float}|null
     */
    private function checkExactCategoryMatch(string $description, User $user): ?array
    {
        if (empty($description)) {
            return null;
        }

        $normalized = $this->categoryLearningService->normalize($description);

        // Try to find exact match in learning data with active category
        $learning = $user->categoryLearning()
            ->where('item_description', $normalized)
            ->where('active', true)
            ->whereHas('category', fn ($q) => $q->where('active', 1))
            ->orderByDesc('usage_count')
            ->first();

        /** @var CategoryLearning|null $learning */

        if ($learning) {
            return [
                'recommended_category_id' => $learning->category_id,
                'match_type' => 'exact',
                'confidence_score' => 1.0,
            ];
        }

        return null;
    }

    /**
     * Match categories for multiple items (batch processing with AI)
     *
     * @param  array  $items  Raw items from AI extraction
     * @param  array<string, mixed>  $context
     * @return array Enriched items with recommended_category_id, match_type, confidence_score
     */
    protected function matchCategoriesForItems(array $items, User $user, AiProviderConfig $config, AiDocument $document, array $context = []): array
    {
        $enrichedItems = [];
        $itemsNeedingAi = [];
        $aiItemIndexMap = [];

        // First pass: Check for exact matches
        foreach ($items as $index => $item) {
            $description = $this->normalizeTransactionItemDescription($item['description'] ?? '');
            $amount = floatval($item['amount'] ?? 0);

            $exactMatch = $this->checkExactCategoryMatch($description, $user);

            if ($exactMatch) {
                // Exact match found locally
                $enrichedItems[$index] = [
                    'amount' => $amount,
                    'description' => $description,
                    'recommended_category_id' => $exactMatch['recommended_category_id'],
                    'match_type' => $exactMatch['match_type'],
                    'confidence_score' => $exactMatch['confidence_score'],
                ];

                $this->appendLocalProcessingHistory(
                    $document,
                    'category_batch_matching',
                    [
                        'path' => 'Exact learning found and used',
                        'description' => $description,
                    ],
                    [
                        'recommended_category_id' => $exactMatch['recommended_category_id'],
                    ]
                );
            } else {
                // No exact match, will need AI
                $aiItemIndex = count($itemsNeedingAi);
                $itemsNeedingAi[$aiItemIndex] = [
                    'description' => $description,
                ];
                $aiItemIndexMap[$aiItemIndex] = $index;
                // Placeholder for now
                $enrichedItems[$index] = [
                    'amount' => $amount,
                    'description' => $description,
                    'recommended_category_id' => null,
                    'match_type' => null,
                    'confidence_score' => null,
                ];
            }
        }

        // If all items had exact matches, return early (no AI call needed)
        if (empty($itemsNeedingAi)) {
            Log::debug('All items matched exactly, no AI call needed', [
                'item_count' => count($enrichedItems),
            ]);

            return array_values($enrichedItems);
        }

        // Second pass: AI matching for items without exact matches
        try {
            $aiMatches = $this->matchCategoriesBatch($itemsNeedingAi, $user, $config, $document, $context);

            // Merge AI results back into enriched items
            // All recommendations (exact or AI) populate recommended_category_id
            foreach ($aiMatches as $aiItemIndex => $aiMatch) {
                $originalIndex = $aiItemIndexMap[$aiItemIndex] ?? null;

                if ($originalIndex !== null && isset($enrichedItems[$originalIndex])) {
                    $enrichedItems[$originalIndex]['recommended_category_id'] = $aiMatch['recommended_category_id'];
                    $enrichedItems[$originalIndex]['match_type'] = $aiMatch['match_type'];
                    $enrichedItems[$originalIndex]['confidence_score'] = $aiMatch['confidence_score'];
                }
            }
        } catch (Exception $e) {
            if (! $this->hasAiFailureFallbackHistory($document, 'category_batch_matching')) {
                $this->appendAiFallbackHistoryAfterFailure(
                    $document,
                    'category_batch_matching',
                    'Category batch matching call failed before a full AI response was produced.',
                    $e,
                );
            }

            Log::error('Category batch matching failed; document processing will fail', [
                'error' => $e->getMessage(),
                'item_count' => count($itemsNeedingAi),
            ]);

            throw $e;
        }

        return array_values($enrichedItems);
    }

    /**
     * Match categories using AI for multiple items in a single batch call
     *
     * @param  array  $items  Items needing AI matching (indexed by original position)
     * @param  array<string, mixed>  $context
     * @return array AI match results indexed by original position
     */
    protected function matchCategoriesBatch(array $items, User $user, AiProviderConfig $config, AiDocument $document, array $context): array
    {
        if (empty($items)) {
            return [];
        }

        $matchingService = new AssetMatchingService($user);

        // Gather similar learning records for context (per item)
        $learningContext = [];
        foreach ($items as $index => $item) {
            $similarLearning = $matchingService->matchCategoryLearning($item['description']);
            if (! empty($similarLearning)) {
                $learningContext[$index] = $similarLearning;
            }
        }

        $resolvedSettings = $this->resolveAiUserSettings($user);
        $categoryPromptContext = $matchingService->resolveCategoryPromptContext(
            $user,
            (string) ($resolvedSettings['category_matching_mode'] ?? AiUserSettingsResolver::DEFAULT_CATEGORY_MATCHING_MODE)
        );

        // Build AI prompt with all items
        $prompt = $this->aiPromptBuilder->buildCategoryMatchingPrompt(
            $items,
            $learningContext,
            $categoryPromptContext['categories_list'],
            $categoryPromptContext['applied_category_matching_mode'],
            $categoryPromptContext['categories'],
            $context,
        );

        $aiResults = $this->requestCategoryBatchMatches($config, $document, $prompt);

        Log::debug('Parsed category matching AI response', ['results' => $aiResults]);

        // Validate and format results
        $matches = [];
        foreach ($aiResults as $result) {
            $itemIndex = $result['item_index'] ?? null;
            $categoryId = $result['recommended_category_id'] ?? null;
            $confidenceScore = $result['confidence_score'] ?? null;

            if ($itemIndex === null || ! isset($items[$itemIndex])) {
                continue;
            }

            // Validate category exists and is active
            if ($categoryId !== null) {
                $categoryExists = $user->categories()
                    ->active()
                    ->where('id', $categoryId)
                    ->exists();

                if (! $categoryExists) {
                    Log::warning('AI suggested invalid/inactive category', [
                        'recommended_category_id' => $categoryId,
                        'item_index' => $itemIndex,
                    ]);
                    $categoryId = null;
                    $confidenceScore = null;
                }
            }

            $matches[$itemIndex] = [
                'recommended_category_id' => $categoryId,
                'match_type' => $categoryId !== null ? 'ai' : null,
                'confidence_score' => $confidenceScore,
            ];
        }

        return $matches;
    }

    private function normalizeTransactionItemDescription(?string $description): string
    {
        return Str::lower(Str::trim((string) $description));
    }

    protected function requestMainExtractionPayload(AiProviderConfig $config, AiDocument $document, string $prompt): array
    {
        return $this->aiStepGateway->extractMainData($config, $document, $prompt);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function requestCategoryBatchMatches(AiProviderConfig $config, AiDocument $document, string $prompt): array
    {
        return $this->aiStepGateway->matchCategoriesBatch($config, $document, $prompt);
    }

    protected function requestAccountMatchResult(AiProviderConfig $config, AiDocument $document, string $prompt): string
    {
        return $this->aiStepGateway->matchAccountId($config, $document, $prompt);
    }

    protected function requestPayeeMatchResult(AiProviderConfig $config, AiDocument $document, string $prompt): string
    {
        return $this->aiStepGateway->matchPayeeId($config, $document, $prompt);
    }

    protected function requestInvestmentMatchResult(AiProviderConfig $config, AiDocument $document, string $prompt): string
    {
        return $this->aiStepGateway->matchInvestmentId($config, $document, $prompt);
    }

    private function appendAiFallbackHistoryAfterFailure(AiDocument $document, string $step, string $prompt, Exception $exception): void
    {
        $this->processingHistoryRecorder->appendAiFallbackHistoryAfterFailure($document, $step, $prompt, $exception);
    }

    private function hasAiFailureFallbackHistory(AiDocument $document, string $step): bool
    {
        return $this->processingHistoryRecorder->hasAiFailureFallbackHistory($document, $step);
    }

    private function appendLocalProcessingHistory(AiDocument $document, string $step, array $context, array $result): void
    {
        $this->processingHistoryRecorder->appendLocalProcessingHistory($document, $step, $context, $result);
    }

    private function appendProcessingHistory(
        AiDocument $document,
        string $step,
        string $prompt,
        string $response,
        ?string $mode = null,
    ): void {
        $this->processingHistoryRecorder->appendProcessingHistory(
            $document,
            $step,
            $prompt,
            $response,
            $mode,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveAiUserSettings(User $user): array
    {
        return $this->aiUserSettingsResolver->resolveForUser($user);
    }
}
