# AI Document Processing (Technical Reference)

This file contains the implementation-oriented material extracted from the main feature specification. It covers architecture, data structures, technical flow, integrations, and operational constraints.

## Assumptions

- Laravel 12 + MySQL + Redis queues are available.
- AI providers require user-supplied API keys and billing setup, except for OpenAI-compatible servers, where the key is optional.
- Storage limits are managed by self-hosted users.
- AI providers and their models come from a static list in `config/ai-documents.php`; OpenAI-compatible servers take a free-text model name. A user can have any number of providers, see "AI Providers and Tasks".
- Original uploaded and imported files are stored by the application; resized images are generated on-the-fly for Vision AI and not persisted.
- AI processing is always asynchronous; email notifications are used for failures and completion.
- PDF text extraction using smalot/pdfparser is always available (no OCR required for text-based PDFs).
- OCR for images is optional and requires either Tesseract (self-hosted) or Vision AI (cloud-based) to be enabled and available.
- If a document contains images but no OCR method is available/enabled, processing fails with clear user notification.
- Per-user AI behavior settings override global config values; null DB values fall back to global config, then safe hardcoded defaults. `ai_enabled = false` blocks AI processing only: uploads, incoming emails and Google Drive imports are still accepted and held in `ready_for_processing` until AI is enabled.

## Backend Scope (Laravel)

- Models and their most important fields:
  - `AiDocument`
    - `status` (enum `App\Enums\AiDocumentStatus`: `ready_for_processing`, `processing`, `processing_failed`, `ready_for_review`, `finalized`, `auto_recorded`, `duplicate`, `awaiting_itemization`, `dismissed`; changed only through `AiDocument::transitionTo()`, which also sets `status_changed_at`), `content_hash`, `document_kind`
      - `ready_for_processing` - Initial state after document submission/import, queued for AI processing, all minimum required data present
      - `processing` - Currently being processed by AI
      - `processing_failed` - AI processing failed after configured retries
      - `ready_for_review` - Processing complete, awaiting user review
      - `finalized` - Transaction created from draft
    - `source_type` (enum: `manual_upload`, `received_email`, `google_drive`)
    - `processed_transaction_data` (JSON, nullable) - the transaction draft. New drafts carry `schema_version: 2`; a draft without it is v1 (same shape, upgraded on read). `App\Services\TransactionDraftService` owns the format: `normalize()` (validate, upgrade, blank stale references), `enrich()` (display data for the viewer and the API), `fromTransaction()` and `toUnsavedTransaction()` (draft → form). See `.ai/docs/specifications/fast-transaction-entry/specification.md` D5
    - `google_drive_file_id` (nullable)
    - `received_mail_id` (nullable, FK to existing received_mails table)
    - `note` (nullable, max 500 characters; passed to the AI as custom instructions)
  - `AiDocumentFile`
    - `ai_document_id` (FK to AiDocument)
    - `file_path` (location in local storage)
    - `file_name`
    - `file_type`
  - `CategoryLearning`
    - `item_description`
    - `category_id`
    - `usage_count`
  - `AiHint`
    - `user_id`, `name`, `trigger_text` (nullable), `hint` (varchar 500), `active` - see "AI Hints" below
  - `AiProviderConfig`
    - `provider` (validated against static list from config)
    - `model` (validated against provider’s model list)
    - `api_key` (encrypted cast, nullable: optional for `openai_compatible`)
    - `name` (nullable), `base_url` (`openai_compatible` only), `vision_enabled`
    - `is_default` - exactly one per user with providers; set by the `creating` hook for the first one and moved only by `makeDefault()`
  - `AiTaskAssignment` (`ai_task_assignments`, unique on `user_id, task`)
    - `task` (enum `App\Enums\AiTask`), `ai_provider_config_id` (nullable; `NULL` = Tesseract, valid for `ocr` only). No row = not assigned
  - `GoogleDriveConfig`
    - `user_id` (foreign key, NO unique constraint - allows multiple configs in future, MVP enforces one per user at application level)
    - `service_account_email` (extracted from JSON, displayed in UI)
    - `service_account_json` (encrypted cast, full JSON credentials)
    - `folder_id` (Google Drive folder ID)
    - `folder_name` (varchar 255, nullable — display name for the import folder) (✅ added in Version 2)
    - `post_import_actions` (JSON array, nullable — replaces `delete_after_import`) (✅ added in Version 2)
    - `processed_folder_id` (varchar 255, nullable, indexed) (✅ added in Version 2)
    - `processed_folder_name` (varchar 255, nullable) (✅ added in Version 2)
    - ~~`delete_after_import` (boolean, default false)~~ (✅ removed in Version 2, migrated to `post_import_actions`)
    - `enabled` (boolean, default true)
    - `last_sync_at` (timestamp, nullable)
    - `last_error` (text, nullable - stores last error message)
    - `error_count` (integer, default 0 - future use for tracking failures)
    - `sync_interval_minutes` (integer) — per-config polling cadence; replaces global `AI_GOOGLE_DRIVE_SYNC_INTERVAL_MINUTES` env var
  - `AiUserSettings`
    - One row per user (`user_id` FK, unique); rows eagerly created for all users at migration time
    - `ai_enabled` (boolean, default false) — hard gate for all AI processing actions
    - `ocr_language` (string(64), default 'eng') — per-user Tesseract/OCR language
    - `image_max_width_vision` / `image_max_height_vision` (unsigned smallint, nullable) — optional Vision API resize cap
    - `image_quality_vision` (unsigned tinyint, default 85) — JPEG quality for Vision API
    - `image_max_width_tesseract` / `image_max_height_tesseract` (unsigned smallint, nullable) — optional Tesseract resize cap (`null` = no downscale; use only to cap very large images that cause resource or timeout issues)
    - `asset_similarity_threshold` (decimal(4,3), default 0.5) — minimum score for asset match candidates
    - `asset_max_suggestions` (unsigned tinyint, default 10) — max asset candidates sent to AI
    - `match_auto_accept_threshold` (decimal(4,3), default 0.95) — score from which a payee/account match is certain (together with `match_min_margin`, default 0.1: the lead over the runner-up): taken without AI confirmation, and the only kind auto-recording accepts. Card endings match accounts too
    - `duplicate_date_window_days` (unsigned tinyint, default 3)
    - `duplicate_amount_tolerance_percent` (decimal(5,2), default 10.0)
    - `duplicate_similarity_threshold` (decimal(4,3), default 0.5)
    - `category_matching_mode` (string(32), default 'child_preferred') — one of `best_match`, `parent_only`, `parent_preferred`, `child_only`, `child_preferred`
    - `document_retention_days` (unsigned smallint, nullable, default `NULL`) — AI documents in a terminal status (`finalized`, `auto_recorded`, `duplicate`, `dismissed`) older than this many days are deleted daily; `NULL` keeps them forever (see "File Storage & Retention")
    - `warn_on_child_mode_without_children` (boolean, default true) — surface warning when child-oriented mode is active but no child categories exist
  - Update existing `ReceivedMail` model to reflect new app behavior. (✅ implemented)
    - Remove `transaction_data`, `processed`, and `handled` flags, as AIdocument processing supersedes them. (✅ implemented)
    - Remove `transaction_id` FK, as transactions are now linked via AiDocument. (✅ implemented)
    - `ReceivedMail` is no longer a standalone entity in the UI; it is linked to `AiDocument` only. (✅ implemented)
    - **Deviation:** ReceivedMail relationship to AiDocument changed from `belongsTo` to `hasOne` (one email can create one document, not the reverse)

- Controllers / APIs:
  - `AiDocumentApiController`
    - Serves as the main API for managing AI documents and their processing lifecycle.
  - `AiProviderConfigApiController`
    - Serves as the main API for managing AI providers (`/api/v1/ai/providers`; the `/api/v1/ai/config` routes are deprecated).
  - `AiTaskApiController`
    - `GET|PATCH /api/v1/ai/tasks` → list the tasks in processing order, and change the given assignments
  - `GoogleDriveConfigApiController`
    - Manages Google Drive configurations and sync operations.
    - `GET /api/v1/google-drive/config` → show current config
    - `POST /api/v1/google-drive/config` → create config
    - `PATCH /api/v1/google-drive/config/{id}` → update config (includes `folder_name`, `processed_folder_id`, `processed_folder_name`, `post_import_actions`)
    - `DELETE /api/v1/google-drive/config/{id}` → delete config
    - `POST /api/v1/google-drive/config/test` → test connection; returns `folder_name`, `file_count`, and `capabilities` map per disposition action
    - `POST /api/v1/google-drive/config/{id}/sync` → manually trigger a one-time sync
    - `GET /api/v1/google-drive/config/{id}/folder-name` → re-fetch display name for a given folder ID; accepts `?folder_id=` query param to support both import and processed folder
    - `GET /api/v1/google-drive/config/{id}/folders` → list child folders accessible to the service account (for folder browser UI); returns `[{ id, name }]`
  - `PayeeStatsApiController`
    - New API endpoint to fetch payee category stats for AI prompt optimization, and also used by PayeeApiController for default category suggestion on payee selection.
  - `AiUserSettingsApiController`
    - `GET /api/v1/ai/settings` → `api.v1.ai.settings.show` — returns fully resolved settings for the authenticated user; includes non-blocking warning payload when `warn_on_child_mode_without_children` is true and no active child categories exist
    - `PATCH /api/v1/ai/settings` → `api.v1.ai.settings.update` — partial update; returns updated resolved settings; PATCH-only, no dedicated reset-to-defaults endpoint
    - Validation via `AiUserSettingsRequest` (thresholds 0.0-1.0, amount tolerance 0.0-100.0, `category_matching_mode` in allowed enum, `document_retention_days` nullable integer 1-3650; upload limits validated from global config only)
    - Serialization: `AiUserSettingsResource`; authorization: `AiUserSettingsPolicy`

- Services / Jobs:
  - `ProcessDocumentService`
    - Orchestrates full document processing pipeline
    - Validates files (type, size)
    - Extracts text/content via injected `TextExtractionService` for all file types:
      - **PDF files:** smalot/pdfparser (native) or Tesseract/Vision API (scanned)
      - **Images (JPG/PNG):** Tesseract binary/HTTP mode → Vision API fallback
      - **Text files (TXT):** Direct read
    - Automatically handles mode selection (binary/http/cloud) based on configuration
    - Prepares AI prompts with transaction type-specific schemas (standard vs investment)
    - Fetches payee category statistics to optimize item categorization
    - Gets the provider of each step from `AiTaskProviderResolver` and checks their models before starting, then calls them through `AiStepGateway` (Prism)
    - Validates AI response against schema
    - Updates document status (centralized status management)
    - Auto-accept threshold, category matching mode, and `ai_enabled` gate sourced from user AI settings. If AI is disabled for the user, `AiProcessingJob` skips the document and leaves it in `ready_for_processing`; the upload (`POST /api/v1/documents`) and reprocess endpoints themselves still accept and queue it, they no longer return 403 `AI_DISABLED`
  - `AiProcessingJob`
    - Wraps ProcessDocumentService for async execution
    - Implements retry logic (3 attempts, 30s delay)
    - Event-driven: dispatches success/failure events, no duplicate status updates
    - shouldNotRetry() for fail-fast on auth/quota errors
  - `AssetMatchingService`
    - Calculates similarity scores using package `edgaras/strsim`
    - Ignores similarity < threshold, to avoid polluting the AI prompt
    - Filters and ranks accounts/payees/investments
    - Returns top N matches if > N exist, else all
    - Formats asset list for AI prompt (ID: Name|Alias)
    - Similarity threshold and max suggestions sourced from user AI settings
  - `DuplicateDetectionService`
    - Queries transactions within date window and amount range
    - Calculates similarity scores for matches
    - Returns array of transaction IDs with scores > threshold
    - Checks: type, date, amount (within tolerance), account/payee/investment
    - Date window, amount tolerance, and similarity threshold sourced from user AI settings
  - `CategoryLearningService`
    - Normalizes item descriptions (lowercase, trim, punctuation)
    - Saves/updates learning records on transaction save
    - Retrieves learning data for AI prompt context
    - Increments usage_count on match
  - `PayeeCategoryStatsService`
    - Shared aggregation service used by `PayeeStatsApiController`, `PayeeApiController`, and `ProcessDocumentService`
    - Computes per-payee category usage for a 6-month window
    - Provides dominant-category data for default payee suggestion and AI document shortcut logic
  - `GoogleDriveService`
    - Handles Google Drive API interactions using service account credentials
    - Uses `google/apiclient` package
    - Key methods:
      - `getFolderName(string $folderId): string` — fetches the Drive folder `name` field for display purposes
      - `listFolders(GoogleDriveConfig $config, ?string $parentId = null): array` — lists direct child folders (queries both root-parented and `sharedWithMe` folders); returns `[{ id, name }]`; limited to 10 results per query (root-parented + `sharedWithMe`), with a `truncated` flag when more pages exist
      - `deleteFile(string $fileId): bool` — calls `files.delete`
      - `trashFile(string $fileId): bool` — calls `files.update` with `trashed = true`
      - `moveFile(string $fileId, string $targetFolderId, string $currentParentId): bool` — calls `files.update` to add new parent and remove old parent
      - `renameFile(string $fileId, string $newName): bool` — calls `files.update` with new name
      - `attemptDisposition(GoogleDriveConfig $config, string $fileId, string $originalName, string $currentParentId): DispositionResult` — tries each action in `post_import_actions` order; returns value object with `success: bool`, `action_used: ?string`, `failure_reasons: array`
    - Error handling:
      - Authentication/permission errors: Throw specific exception (triggers config disable)
      - Other errors: Log and continue (silent fail)
  - `GoogleDriveMonitorJob`
    - Handles scheduled monitoring of Google Drive folders for new files
    - Runs for all users with `enabled = true` in `google_drive_configs`
    - Eligibility check uses each config's `sync_interval_minutes` (scheduler trigger remains every minute)
    - For each eligible config:
      - Dispatches `ProcessGoogleDriveConfigJob($config->id)` to queue
  - `CreateAiDocumentFromSource`
    - Handles `EmailReceived` and `DocumentImported` events
    - Creates `AiDocument` records for received-email and Google Drive sources
    - For received email, stores cleaned email body content as a text file for downstream processing
    - A failed email import leaves no document or file behind, and the queue tries it 3 times
    - Email attachments are ignored in the MVP
  - `MailHandler`
    - Persists incoming email content into `ReceivedMail`
    - Fires the `EmailReceived` event that starts AI document creation for email sources
  - `AiUserSettingsResolver`
    - Provides effective per-user AI settings with fallback precedence: user DB value → global config → safe hardcoded default
    - Row created on first access as fallback to the eager migration backfill
    - Used by all AI processing services to retrieve user-scoped configuration

- Events / Notifications:
  - **Ingestion Events:**
    - `EmailReceived` event fired when an email is captured (replaces IncomingEmailReceived)
    - `DocumentImported` event fired when a file is imported from Google Drive
    - `CreateAiDocumentFromSource` handles both events and creates or finalizes the corresponding `AiDocument` source records
    - MailHandler fires `EmailReceived` with a `ReceivedMail` instance
    - For email sources, the listener stores cleaned email body content as a text file for downstream processing
  - **Processing Events:**
    - `AiDocumentProcessedEvent` - Fired on successful processing (status → ready_for_review)
    - `AiDocumentProcessingFailedEvent` - Fired on processing failure and carries the document plus error details (`errorMessage`, `exceptionClass`, `errorCode`)
  - **Email Notifications:**
    - `SendAiDocumentProcessedNotification` - Queued listener for success emails
    - `SendAiDocumentProcessingFailedNotification` - Queued listener for failure emails with error details
    - Google Drive import success and failure notifications are sent directly from `ProcessGoogleDriveConfigJob` using user notifications, not AI-document events
  - **Notification Details:**
    - **Privacy rule for all AI document and import emails:** no amount, payee, account, file name or raw error text. Emails name the document kind, how it arrived (`AiDocumentSource::label()`), the date it arrived and the transaction type, and say what to do. Everything else is on the linked page. Shared details list: `resources/views/emails/partials/ai-document-details.blade.php`
    - **Processing success (ready for review or auto-recorded)**
      - Mailable: `App\Mail\AiDocumentProcessed`
      - Subject: "A document is waiting for your review" / "A transaction was recorded for you to check"
      - Content: details list; for review, why it needs the person, mapped from `processed_transaction_data.auto_record.failed_gate` (or a `conflicts_with` origin) to a fixed sentence per gate (the gate's own reason text names the payee, so it is never used); a button to the document; when more than one document is waiting for the same action, the total and a link to the list filtered by `status=ready_for_review` or `review=auto-recorded`, with `date_from` set to the oldest counted document, because the list shows only the last 90 days by default
      - View: `resources/views/emails/ai-document-processed.blade.php`
    - **Dismissed as not financial**
      - Mailable: `App\Mail\AiDocumentDismissedNonFinancial`; details list, "no action needed", a button to the document to reprocess it if wrong
    - **Processing failure (after depleting retries)**
      - Mailable: `App\Mail\AiDocumentProcessingFailed`
      - Subject: "A document could not be processed"
      - Content: details list and one next step for the error category, classified from the error message with the same patterns `AiProcessingJob` uses to stop retrying: `credentials` (adds an AI settings button), `limit`, `other`. The raw message stays in the log only, because provider errors can quote the document
      - View: `resources/views/emails/ai-document-processing-failed.blade.php`
    - **Old unprocessed documents reminder (retention cleanup)**
      - Mailable: `App\Mail\AiDocumentsAwaitingAction`, sent from `CleanupOldAiDocuments` (not via an event)
      - Subject: "Old AI documents are waiting for you"
      - Content: number of old unprocessed documents, the retention period, a button linking to the AI document list pre-filtered to unprocessed documents received before the cutoff date
      - View: `resources/views/emails/ai-documents-awaiting-action.blade.php`
      - Sent at most once per user per run (daily), only when such documents exist
    - **Google Drive import notifications**
      - Sent from `ProcessGoogleDriveConfigJob` via user notifications
      - Success path uses `GoogleDriveImportSuccess`
      - Failure path uses `GoogleDriveImportFailed`
      - On authentication or permission failures, the configuration is disabled before the failure notification is sent; the failure mail then says the import was turned off, otherwise that the scheduler will retry it. After a failed manual (full-folder) sync it asks to start it again instead, because the scheduled import only looks at files changed since the last sync. The latest raw error is shown only on the Google Drive settings page (`last_error`) until the next successful import
      - The success mail lists only non-zero skip counts and the number of files whose post-import action (delete, trash, move or rename) failed. There is no separate list of these files: each name is shown on its own document as usual, and the log has the file IDs and reasons. If AI processing is off, the mail says the documents wait until it is turned on
    - All of these are sent in the user's `language`: mailables via `Mail::to()->locale()`, notifications through `User::preferredLocale()`
    - To look at them: `vendor/bin/sail artisan app:mail:preview hu` (`App\Console\Commands\PreviewMails`) sends every variant to the local Mailpit with sample data that is rolled back. It refuses to run outside a local environment that sends to Mailpit. Add new AI document or import mails to it

## Frontend Scope (Vue + Bootstrap)

- Pages / Routes:
  - `Documents Index` - `/ai-documents`
    - Features: DataTable with filters (status, source_type), pagination, search
  - `Document Review` - `/ai-documents/{id}`
    - Features: file preview, draft transaction display, finalize button, reprocess button
  - `AI Settings` - `/user/ai-settings`
    - Presents a dedicated AI settings page instead of reusing the general user settings page
    - Includes environment information for incoming email handling and local OCR availability
  - `AI providers` - `/user/ai-settings` (`AiProviderSettings.vue`, form: `AiProviderForm.vue`)
    - Features: list of providers with their assigned tasks, default marker, add/edit in a modal, test connection, set as default, delete
  - `AI tasks` - `/user/ai-settings` (`AiTaskSettings.vue`)
    - Features: one select per task, naming the provider that "Default" or "Automatic" stands for; warnings for an assigned provider that can't do the task
    - `AiSettings.vue` loads the providers and tasks for both cards, as each shows data of the other
  - `Google Drive Settings` - `/user/ai-settings`
    - Features:
      - Service account email display
      - Service account JSON upload (file input + existing paste textarea with show/hide toggle)
        - File input accepts `.json`; browser-side `FileReader` populates the textarea; validation rejects non-JSON and files over 100 KB
      - Folder name input group (editable, max 255 chars) with re-fetch button; folder ID displayed below in read-only style
        - Re-fetch overwrites an empty field automatically; prompts confirmation if the field already has content
      - Folder browser: "Browse" button opens a modal listing Drive folders accessible to the service account; selecting a folder populates the ID and triggers a name re-fetch
      - Post-import disposition: labelled checkbox group ("After successful import") replacing the old delete toggle
        - Actions in fixed priority order: Delete permanently → Move to Trash → Move to Processed folder → Rename with `processed_` prefix
        - Selecting "Move to Processed folder" reveals a sub-form with processed folder ID input (URL-parsing), name input, and re-fetch button
        - After test connection, each checkbox shows a capability badge (Verified / Warning / Not tested) based on the `capabilities` map returned by the test endpoint
        - A collapsible tip block explains the `yaffa.txt` real-file testing approach
      - Sync interval field (minutes; per-config cadence)
      - Enabled toggle and manual sync button
      - Last sync timestamp display
      - Connection test button; on success, auto-populates `folder_name` if empty
      - Per-user configuration management within the AI settings page
  - `AI behavior settings` - `/user/ai-settings`
    - Features: AI-on/off toggle, OCR language, Vision API and Tesseract image constraints, matching thresholds, duplicate-detection settings, category matching mode
    - UX warning: non-blocking alert when child-only/child-preferred mode is active but user has no active child categories; save remains allowed
  - **ReceivedMail UI:**
    - No user-facing pages or CRUD actions for `ReceivedMail`, as these are now exposed as AiDocument sources.

## Processing Flow

1. User submits document (web, email, or Google Drive).
   - When a submission contains multiple files, it is still considered to be one AiDocument.
   - E.g. a longer receipt could be attached using multiple photos
2. `AiDocument` record created with status `ready_for_processing` (initial state).
3. `AiProcessingJob` runs:
   - Uses `TextExtractionService` to extract text from all file types
   - Images are read by Tesseract (binary or HTTP), by a provider, or by the first one that works, depending on the `ocr` task
   - Builds AI prompt with transaction type-specific schemas (standard vs investment)
   - Includes normalized assets and category learning data
   - Calls the AI provider of each step via Prism, in separate requests
     - Extract generic transaction details (date, amount, payee, accounts, investment, currency)
     - Identify account(s)/payee/investment matches from user's database using local exact match or AI-assisted matching
     - For withdrawals and deposits, if items are detected, try to identify line item level category mappings. Either use local exact match or AI-assisted matching based on item description.
   - Validates output schema
   - Stores JSON draft in `processed_transaction_data` (`schema_version: 2`)
4. Status set to `ready_for_review` and email notification sent.
5. User opens document review (`/ai-documents/{id}`) and can view extracted details.
   - "Extracted details" tab displays all transaction data comprehensively
   - Finalize button triggers transaction form
   - Alternatively, the account details page lists the open documents whose identified account is that account, and finalizes them in place: it loads the enriched draft from `GET /api/v1/documents/{aiDocument}` and opens the same form. Both pages go through `resources/js/ai-documents/lib/openFinalizeForm.js`, which passes the document as `detail.aiDocumentId` of the `initiateCreateFromDraft` event; the form modals use it for that one draft (it overrides their `aiDocumentId` prop and is cleared by the next draft or schedule instance). The payee alias offer after saving is only made on the document page
6. Transaction Form Integration:
   - Frontend calls existing transaction form component (reuse from transactions feature)
   - The form receives prepopulated data from `processed_transaction_data` JSON
   - If there are at most 5 line items and the screen is at least `lg` wide (always for investments), the form is displayed in the modal container; otherwise, the full page transaction form opens (`MAX_ITEMS_IN_MODAL` in `resources/js/ai-documents/lib/openFinalizeForm.js`, shared with transaction templates)
   - Field mapping should be automatic based on existing transaction form structure and JSON structure
   - User can edit any field before saving
   - The database is checked for duplicates, and warning is displayed above form (if present)
7. Details for the item-level category mapping:
   - Each item in the `items` array is rendered as a separate line item in the transaction form
   - The `amount` field maps to the line item amount
   - If `recommended_category_id` is provided, and the `match_type` is `exact`, or if the `confidence_score` is above a certain threshold, preselect that category in the dropdown
   - User can change category selection freely, and buttons are added to allow or deny AI suggestions
8. User saves transaction form:
   - Transaction created via existing transaction creation endpoint
   - `ai_document_id` added to transaction record
   - `AiDocument` status updated to `finalized`
   - Category learning records created/updated based on final item-category mappings
   - The modal is closed or the user is redirected to the transaction details page (optionally, they can select to return to the document list)
   - The success message (toast or bootstrap alert) is based on the container used, and includes a link to view the created transaction
   - When the transaction is saved successfully, then increment the usage_count for each CategoryLearning record used in the transaction items, which was not overridden by the user.

A few notes on the statuses

- Since Fast Transaction Entry phase 2, `ProcessDocumentService::process()` ends in `decideOutcome()` (under a per-user `Cache::lock("ai-decide:{userId}")`): the same `content_hash` as another document, or the same purchase as a recorded transaction (`SameEventClassifier`), closes the document as `duplicate`; everything else becomes `ready_for_review`. See `.ai/docs/features/fast-transaction-entry/lifecycle-and-duplicates.md`.

- The user cannot directly change the status, except some activities performed by them, triggering status changes. E.g. finalize a transaction.
- This means, that `processing_failed` status cannot be forced into transaction creation, but a reprocessing can be requested. This means, that the general processing transaction should be restarted by the responsible jobs.

## Matching & Learning

- Asset matching (accounts, payees, investments):
  - Use `edgaras/strsim` package to calculate similarity scores
  - Send all matches if < N; otherwise send top N sorted by similarity score descending.
  - AI returns best single match only, or N/A if no match. An ID that was not in the list sent is rejected (`ProcessDocumentService::listedId()`).
  - For investments, match against `name`, `code`, and `isin` fields.

- Category learning
  - **Exact Local Matching:**
    - Flat table with normalized item descriptions (`item_description` field in `category_learning` table).
    - Normalization: lowercase, trim, remove punctuation.
    - If exact normalized match found with active category, use immediately (no AI call).
    - Match type: `'exact'`, confidence score: `1.0`.
  - **AI-Assisted Matching (Batch Processing):**
    - When no exact match exists, batch all unmatched items in single AI call for efficiency.
    - Gather similar learning records per item using `edgaras/strsim` package with 0.5 threshold (configurable).
    - Provide AI with: item descriptions, similar learning patterns, and full active category list.
    - AI returns: `recommended_category_id`, `confidence_score` (0.0-1.0) per item.
    - Validate category exists and is active before accepting AI suggestion.
    - Match type: `'ai'`, confidence score from AI response.
  - **Learning Storage:**
    - Category learning records created/updated only on transaction save (not during AI processing).
    - Usage count incremented when user accepts suggested category without modification.

## Duplicate Transaction Detection

- This is not part of the AI processing, but performed before transaction finalization: `POST /api/v1/documents/{aiDocument}/check-duplicates` → `AiDocumentApiController::checkDuplicates()` → `DuplicateDetectionService::findDuplicates()`.
  - Unprocessed document (no `processed_transaction_data`): `400`. Draft without a date: `200` with an empty `duplicates` list.
- Match data: `DuplicateDetectionService::matchDataFromDraft()` flattens the stored draft (see `ProcessDocumentService::buildTransactionData()`), so matching uses the resolved IDs, not the AI's unresolved `raw` payload:
  - `date` (top-level, falling back to `raw.date`), `config_type`, `transaction_type`.
  - Standard: `account_from_id`, `account_to_id` from `config`; `amount` from `config.amount_from`, falling back to `raw.amount`. A `0` amount (stored when the AI found none) is treated as unknown and left out.
  - Investment: `account_id`, `investment_id` from `config`; no `amount` (see scoring below).
  - IDs are cast to int (scoring compares with `===`); null/missing keys are dropped. A legacy draft holding only `raw` still works via the fallbacks.
- Candidates: the user's transactions dated within ±`duplicate_date_window_days` (default 3) of the draft date. When the draft has a `config_type`, only transactions of that type are considered; a draft without one (e.g. a legacy `raw`-only draft) is matched against all configuration types.
- Scoring (`calculateSimilarity()`): points earned divided by the maximum possible points.
  - Date within the window: 1 point (out of 1).
  - Amount, only if the draft has one (out of 2): 2 points for an exact match, 1 point within `duplicate_amount_tolerance_percent` (default 10%) of the candidate's amount. The candidate's amount is the sum of its transaction items; investments (and any candidate without items) yield `0` and never score on amount.
  - Assets (out of 2): 1 point per matching ID — `account_from_id`/`account_to_id` for standard transactions (the payee is `account_to` for withdrawals), `account_id`/`investment_id` for investments.
- A candidate is returned when its similarity is strictly above `duplicate_similarity_threshold` (default 0.5). Date and exact amount alone score 3/5 = 0.6.
- Matches are sorted by similarity, highest first. All three settings are per user (`ai_user_settings`).

## Retry Strategy (Hybrid)

- Max retries: 3
- Delay: 30 seconds
- Fail-fast for auth/quota errors.
- Retry for transient/LLM non-deterministic responses.
- No user action required for retries, and there's no user notification until final outcome (success or failure).

## File Storage & Retention

- **Storage structure:**
  - Original files: `storage/app/ai_documents/{user_id}/{document_id}/{filename}`
  - Use Laravel's `Storage` facade with `local` disk
  - File naming: preserve original filename, prepend timestamp if duplicate
- **Image resizing:**
  - Performed on-the-fly using **intervention/image** package
  - Optionally resize to max pixels defined by the user. This can be different for Tesseract vs Vision API based on user preference and performance considerations.
  - Resized images not persisted (memory only, temporary for Vision API call)
  - Original files always retained
- **Retention (opt-in):**
  - Setting: `ai_user_settings.document_retention_days` (unsigned smallint, nullable; validated as an integer between 1 and 3650), edited in the "Document retention" section of the AI behavior settings form (`AiBehaviorSettings.vue`) or via `PATCH /api/v1/ai/settings`. `NULL` (the default, blank in the form) keeps everything, as deletion is irreversible. It is a per-user setting, independent of `ai_enabled`, so retention keeps working for users who switched AI processing off. There is no environment variable or global default
  - Command: `php artisan ai-documents:cleanup-old-files {userId?}`, scheduled daily at 03:30 (only on the container with `RUNS_SCHEDULER`). The optional `userId` scopes a run to one user; the "Old AI document cleanup" button on the maintenance page queues the command for the current user, and is disabled until a retention period is set. The command name predates the current behavior and was kept for compatibility
  - The command finds the users having a retention period (`document_retention_days > 0`) and dispatches `App\Jobs\CleanupOldAiDocuments` for each of them. The job resolves the period through `AiUserSettingsResolver`, so a queued job does nothing if the user cleared the setting in the meantime
  - "Old" means both `created_at` **and** `updated_at` are older than the retention period (`AiDocument::olderThan()` scope), so a document touched recently (e.g. reprocessed) is never old
  - **Old documents in a terminal status** (`finalized`, `auto_recorded`, `duplicate`, `dismissed`) **are deleted**, together with their `ai_document_files` rows, the files on the `local` disk, and the linked `ReceivedMail` (which holds the stored email body, the main source of database growth). The user is not notified about these deletions
  - The transaction created from a deleted document is **kept**: `transactions.ai_document_id` is a loose reference (`nullOnDelete`; the transaction only loses its "source document" link). This holds for every way of deleting a document, the retention cleanup and the manual delete action alike
  - **Old documents in any non-terminal status** (`ready_for_processing`, `processing`, `processing_failed`, `ready_for_review`, `awaiting_itemization`) are never deleted. Instead, the job sends the owner one `App\Mail\AiDocumentsAwaitingAction` email per run (not per document) with the number of such documents and a link to `ai-documents.index?status=unprocessed&date_to=<cutoff date>`. This repeats on every daily run until the user finalizes or deletes them. `unprocessed` is a UI-only pseudo status of the list's status filter (every non-terminal status, applied client-side in `AiDocumentTable.vue`); the API index endpoint's `status` parameter accepts it too and filters server-side (used by the account details page's open AI documents card)
  - "Processed" deliberately means a terminal status. A `ready_for_review` draft still needs the user's decision, so it is treated as unprocessed
  - The deleted documents' Google Drive files are not touched. A Drive-sourced document whose file is still in the monitored folder can be re-imported as a duplicate by a manual (full) sync, as the deduplication relies on `google_drive_file_id` (see "Deleted AiDocument handling" below). This can only happen when the post-import actions don't remove/rename the file. Therefore a SweetAlert warning is shown when the user enables or changes the retention period in the settings form, and in the maintenance page's cleanup confirmation, if they have an enabled Google Drive config with no post-import action (`User::googleDriveKeepsImportedFiles()`; the settings page receives it as `aiSettingsPageMeta.drive_keeps_imported_files`). Scheduled runs cannot ask for confirmation
  - Only paths recorded in `ai_document_files.file_path` are removed from disk. Afterwards the document's own directory (`ai_documents/{user_id}/{document id or uuid}`) is removed if it is empty; any other directory level, and a directory still containing untracked files, is left alone
  - Text pasted into the upload form is stored like any other file (`ai_documents/{user_id}/{document_id}/text_input_<timestamp>.txt`, tracked in `ai_document_files`), so it is read, viewed and cleaned up the same way. Rows created by an earlier bug (`file_path = '1'`) are repaired by a migration
- **File upload limits:**
  - Max files per submission: 3 (configurable via `AI_DOCUMENT_MAX_FILES_PER_SUBMISSION`)
  - Max file size: 20MB per file (configurable via `AI_DOCUMENT_MAX_FILE_SIZE_MB`)
  - Allowed types (configurable via `AI_DOCUMENT_ALLOWED_TYPES`): pdf, jpg, jpeg, png, txt

## Google Drive Monitoring

- **Service Account Configuration (MVP):**
  - Uses Google Cloud Service Account for authentication (no OAuth flow required)
  - Credentials stored in `google_drive_configs` table (one per user for MVP, database allows multiple for future)
  - Service account JSON key uploaded by user and stored encrypted
  - Service account email extracted from JSON and displayed in UI (non-sensitive identifier)
  - User must manually share target Google Drive folder with service account email
  - **MVP Enforcement:** Application-level check prevents multiple configs per user (database allows it for future expansion)
- **Folder Selection:**
  - Manual folder ID input in settings UI
  - Smart URL parsing: UI extracts folder ID from full Drive URL automatically
    - Example: `https://drive.google.com/drive/folders/1a2b3c4d5e6f` → extracts `1a2b3c4d5e6f`
  - Tooltip with example URL format and extraction instructions
  - Validation during test connection
  - Each folder ID field is paired with a `folder_name` display-name field (varchar 255, nullable):
    - Editable text input (max 255 chars) stored in `google_drive_configs.folder_name`
    - Re-fetch button calls `GET /api/v1/google-drive/config/{id}/folder-name`; overwrites the field only if it is empty, or the user confirms an overwrite
    - On successful test connection, if the response includes `folder_name` and the local field is empty, auto-populated
    - Folder ID remains visible below the name field in a read-only style
    - Folder name is cosmetic only and must never be used as a lookup key; nullable — clearing it is valid
  - Folder browser button opens a modal listing Drive folders visible to the service account:
    - Queries both root-parented and `sharedWithMe` folders; limit 10 per request
    - Selecting a folder populates the ID and triggers a name re-fetch
    - Button disabled with tooltip when config is not yet saved
    - UI note: "Only folders shared with the service account are shown"
  - The same display-name and browser pattern applies to the optional Processed folder (see Post-Import Disposition)

- **Service Account JSON Validation:**
  - Must be valid JSON format
  - Required Google service account keys validated:
    - `type` (must be "service_account")
    - `project_id`
    - `private_key_id`
    - `private_key`
    - `client_email`
    - `client_id`
    - `auth_uri`
    - `token_uri`
  - Extract `client_email` and store separately for UI display
  - Full JSON stored encrypted (never exposed in API responses)

- **UI Security:**
  - Service account JSON field: password type with show/hide toggle button
  - Follow Vue best practice for password visibility toggle
  - Placeholder text changes based on create/update mode:
    - Create: "Paste your Google Cloud Service Account JSON key"
    - Update: "Leave blank to keep existing credentials"
  - Never populate field from backend (always empty on load)
  - Support `__existing__` placeholder for test connection
- **File Tracking:**
  - Store `google_drive_file_id` in `ai_documents` table (varchar 255, nullable, indexed)
  - Duplicate prevention: Check if `google_drive_file_id` exists before importing
  - Deleted AiDocument handling: If user deletes AiDocument but file still exists in Drive, re-import on next sync (no permanent skip list)
  - Track `last_sync_at` timestamp in `google_drive_configs` table
- **Monitoring Schedule:**
  - Job: `App\Jobs\GoogleDriveMonitorJob`
  - Current behavior: configurable via user settings
  - Only processes configs with `enabled = true`
  - Manual trigger: User can request one-time sync via UI button (queues job immediately)

- **File Import Flow:**
  1. List files from folder (filter by modified date > last_sync_at; skip files named exactly `yaffa.txt`; skip files whose name starts with `processed*`)
  2. For each file:
     - Check if `google_drive_file_id` exists in `ai_documents` (skip if duplicate)
     - **Download file first** to `storage/app/ai_documents/{user_id}/{temp_id}/{filename}`
     - **Only if download succeeds**, create AiDocument record with `google_drive_file_id`
     - Fire `DocumentImported` event (existing listener handles rest)
     - Call `GoogleDriveService::attemptDisposition()` — tries each action in `post_import_actions` order, stops at first success
     - Attach `DispositionResult` to the import notification payload; a failed disposition does not fail or roll back the completed import
  3. Update `last_sync_at` on config
  4. One file = one AiDocument (no grouping)

- **Post-Import File Disposition:**
  - Replaces the former `delete_after_import` boolean flag
  - Stored in `google_drive_configs.post_import_actions` (JSON array of action keys); null/empty means no action — file is left in place
  - Disposition actions (fixed priority order, cannot be reordered by user):

    | Priority | Key                 | What it does                                        | Required permission                      |
    | -------- | ------------------- | --------------------------------------------------- | ---------------------------------------- |
    | 1        | `delete`            | Permanently removes the file from the folder        | `drive` scope + file owner               |
    | 2        | `trash`             | Moves the file to the owner's Trash                 | Same constraints as delete               |
    | 3        | `move_to_processed` | Moves the file into a configured "Processed" folder | Write/editor access to the target folder |
    | 4        | `rename_processed`  | Renames file to `processed_<original_name>`         | Write/editor access to the file itself   |

  - In the common Gmail-owner + service-account-editor model, `delete` and `trash` will fail because the Drive API only lets the file owner permanently delete or trash files they own. `move_to_processed` and `rename_processed` require only editor access and succeed in this model.
  - `processed_folder_id` (varchar 255, nullable, indexed) and `processed_folder_name` (varchar 255, nullable) stored in `google_drive_configs`; required when `post_import_actions` contains `move_to_processed`; must differ from the import `folder_id`
  - If all enabled actions fail, the import notification includes a non-blocking warning
  - Migration note: existing rows with `delete_after_import = true` were converted to `post_import_actions = ["delete", "trash"]`; the column was then dropped

- **Error Handling:**
  - **Authentication/Permission Errors** (fail-fast):
    - Invalid service account JSON
    - Service account not shared the folder
    - Insufficient permissions
    - **Action:** Set `enabled = false`, store error in `last_error`, send email notification to user
  - **Other Errors** (silent fail for MVP):
    - Network timeouts
    - API rate limits
    - Individual file download failures
    - **Action:** Log error, continue processing remaining files
  - **Future Enhancement:** Track `error_count`, notify user after N consecutive failures

- **Connection Testing:**
  - Endpoint: `POST /api/v1/google-drive/config/test`
  - Tests performed:
    - Authenticate with service account JSON
    - Access specified folder (verify read permission); extract folder `name` for display
    - List files (return count)
    - Capability check for all disposition actions (see below)
  - **Disposition capability check:**
    - Primary strategy: uses a file named exactly `yaffa.txt` placed by the user in the import folder
      - Probes actions in priority order; the first success stops the cascade; remaining actions are `null`
      - If `delete` succeeds, the file is gone; other capabilities cannot be tested in that run
      - If `move_to_processed` succeeds, `rename_processed` is inferred as `true` (both require editor write access)
      - If `processed_folder_id` is not yet configured, `move_to_processed` is returned as `null` (unknown), not `false`
    - Fallback strategy (no `yaffa.txt` found): uses a service-account-owned temp file; results marked `capabilities_source: "estimated"` and a UI notice is shown — these approximate the service account's own permissions, not its ability to modify user-owned files
    - Response includes `recommended_actions` based on the highest-priority action that returned `true`
    - `yaffa.txt` is excluded from regular import scans (silently skipped) regardless of other filter conditions
  - Response example (typical Gmail-owner + editor scenario):
    ```json
    {
      "folder_accessible": true,
      "folder_name": "YAFFA Import",
      "file_count": 3,
      "capabilities_source": "real_file",
      "capabilities": {
        "delete": false,
        "trash": false,
        "move_to_processed": true,
        "rename_processed": true
      },
      "recommended_actions": ["move_to_processed", "rename_processed"]
    }
    ```

- **Service Account Setup Instructions (for users):**
  1. Create Google Cloud Project
  2. Enable Google Drive API
  3. Create Service Account
  4. Download JSON key file
  5. Share target Google Drive folder with service account email (visible in key file as `client_email`)
  6. Paste folder ID (or full URL) and JSON contents into YAFFA settings
  7. Test connection before saving

- **Non-MVP (Future Improvements):**
  - OAuth2 flow for end-user authentication (easier UX, no service account sharing needed)
  - Multiple folder monitoring per user (database already supports it)
  - Track consecutive error count, auto-disable after threshold
  - Permanent skip list for user-deleted documents
  - Pagination for folder browser (currently limited to 10 results per request)

## Email Content Cleanup

- To optimize AI token usage, implement email content cleanup before AI processing.
- Extend existing cleanup from `ProcessIncomingEmailByAi::cleanUpText()`:
  - Remove image references: `[image:.*?]`
  - Remove link references: `<http[^>]+>`
  - Remove inline styles (style attributes, `<style>` tags)
  - Remove inline SVG elements
  - Remove base64-encoded data URIs
  - Strip unnecessary HTML tags while preserving text structure
  - This lossy text-oriented cleanup (`CreateAiDocumentFromSource::cleanHtmlContent()`) is only applied to the copy used for the AI prompt, never to `ReceivedMail.html` itself
  - `ReceivedMail.html` (the column rendered to the user via `v-html` in `AiDocumentEmailViewer.vue`) is sanitized separately: `MailHandler` runs the raw inbound HTML through `EmailHtmlSanitizerService` (HTMLPurifier, allowlist-based) before it is ever persisted, and the frontend re-sanitizes with DOMPurify before rendering, as defense in depth

## Testing & Development Tools

- **Email Simulation Command:** `php artisan app:simulate-incoming-email`
  - Purpose: Test email reception and AI document creation locally without actual SMTP/mailbox setup
  - Options:
    - `--from=EMAIL` - Sender email address (creates user if --create-user enabled)
    - `--subject=TEXT` - Email subject line
    - `--text=TEXT` - Plain text email body
    - `--html=HTML` - HTML email body
    - `--sync` - Process synchronously (skip queue, for debugging)
    - `--create-user` - Auto-create user if sender doesn't exist
  - Implementation:
    - Builds proper MIME multipart/alternative messages compatible with beyondcode/laravel-mailbox
    - Uses InboundEmail::fromMessage() to create mailbox-compatible objects
    - Invokes MailHandler directly
    - Supports text-only, HTML-only, or multipart messages
    - Event::fake() used when --sync to prevent duplicate processing

## OCR & Vision Processing Strategy

### Overview

YAFFA supports three methods for extracting text from documents, with automatic fallback based on file type and configuration:

1. **PDF Text Extraction** (always available)
   - Library: `smalot/pdfparser`
   - Use case: Text-based PDFs (invoices, statements, emails saved as PDF)
   - No OCR required, fastest method
   - Automatically used for all PDF files

2. **Tesseract OCR** (optional, self-hosted)
   - Library: Command-line `tesseract` via Symfony Process
   - Use case: Scanned documents, photo receipts, images
   - Requires: System installation OR Docker container
   - Configuration: `TESSERACT_ENABLED=true` + `TESSERACT_MODE=binary|http`
   - Cost: Free (compute only)
   - Accuracy: Good for high-resolution images
   - Binary mode: Local execution via PHP Process
   - HTTP mode: Docker sidecar via `franky1/tesseract-ocr` image (optional service in docker-compose.yml)

3. **Vision AI** (optional, cloud-based)
   - Library: Prism integration with OpenAI/Gemini vision models
   - Use case: Complex receipts, handwritten notes, low-quality scans
   - Requires: a provider with a vision-capable model and `vision_enabled` (`AiProviderConfig::canReadImages()`)
   - Cost: API token usage (~$0.01-0.05 per image depending on model)
   - Accuracy: Excellent, especially for complex layouts

### Processing Logic

**For PDF files:**

- Always attempt text extraction with smalot/pdfparser first
- If successful (text extracted), proceed with AI text completion
- If extraction is empty (scanned PDF), no OCR fallback is currently applied; processing fails with "No text could be extracted"

**For image files (JPG, PNG):**

`AiTaskProviderResolver::ocrChoice()` decides what may read them. If the user chose Tesseract or a provider for the `ocr` task, only that one is used and its failure fails the document, with a message naming the cause. If the task is not assigned:

- Check if Tesseract is enabled AND available:
  - If yes: Run Tesseract OCR on image (optionally downscaled if user has configured `image_max_width/height_tesseract`; default is no downscale)
  - If no, or if it finds no text or fails: check if the default provider can read images
    - If yes: Resize image to 2048px max, send to Vision AI via Prism
    - If no: **Fail processing** with `OcrUnavailableException` error, notify user

**For text files (TXT):**

- Direct `file_get_contents()`, no OCR needed

### Configuration

**Environment Variables:**

```env
# Tesseract OCR Configuration
TESSERACT_ENABLED=true              # Enable Tesseract OCR for image processing
TESSERACT_MODE=binary               # 'binary' (local) or 'http' (Docker sidecar)
TESSERACT_PATH=/usr/bin/tesseract   # Path to tesseract binary (binary mode only)
TESSERACT_HTTP_HOST=tesseract       # Docker service name (http mode only)
TESSERACT_HTTP_PORT=8888            # Docker service port (http mode only)
TESSERACT_HTTP_TIMEOUT=30           # Request timeout in seconds
TESSERACT_LANGUAGE=eng              # OCR language (eng, fra, deu, etc.)
```

**User Workflow:**

1. User adds an AI provider in the AI settings, with a model that can read images if needed
2. The operator chooses the Tesseract mode: binary (local), http (Docker), or none
3. Optionally, the user selects what reads images in the AI tasks card
4. If images uploaded without OCR, clear error message with remediation steps

### Docker Deployment

**Optional Tesseract Service (docker-compose.yml):**

Added to `docker/docker-compose.yml` with smart profile-based activation

## AI Providers and Tasks

Design rationale: `.ai/docs/specifications/ai-providers-and-tasks/specification.md`.

### Providers

- Providers and models are listed in `config/ai-documents.php` (`providers`), with `vision` and `supported` flags. `supported => false` hides an entry for new selections; existing configurations keep working until it is removed. `openai_compatible` takes a base URL and any model name.
- There is no limit on the number of providers, and duplicates are allowed. The first one becomes the default. The default can't be deleted while others exist (`409`, `DEFAULT_PROVIDER_IN_USE`).
- `AiProviderConfig::lockForUser()` must be called, inside a transaction, before changing a user's set of providers.
- **Stored key rule:** a stored key is only used with the provider and base URL it was saved for, so a leaked settings token can't have it sent to another server. `AiProviderConfigRequest` is the only place that decides which key applies (`newApiKey()`, `usesStoredApiKey()`, `effectiveApiKey()`). The key is never returned, only `has_api_key`. An update that changes the provider, model, URL or key returns `409` (`PROVIDER_CHANGED`) if another request changed one of them after this one was validated, so values of two updates are never mixed.
- `AiProviderConfig::buildPrismConfig()` always passes the key, as an empty string if there is none. Prism fills missing values from its own config, so leaving it out would send the operator's `OPENAI_API_KEY` to the user's server.

### Tasks

| Task (`App\Enums\AiTask`) | Covers | If not assigned |
|---|---|---|
| `ocr` | Reading images | Tesseract, then the default provider if it can read images |
| `document_extraction` | Core values and line items, in one request | Default provider |
| `record_matching` | Matching account, payee and investment | Default provider |
| `category_matching` | Matching line items to categories | Default provider |
| `import_profile_suggestion` | CSV import profile suggestion (see `qif-csv-import`) | Default provider |

- `AiTaskProviderResolver` is the only place that picks a provider: `providerFor()`, and `ocrChoice()` for images. `providerFor()` refuses the `ocr` task, so that a "Tesseract only" choice can't be bypassed by mistake.
- Deleting a provider deletes its assignments, so its tasks go back to the default.
- `PATCH /api/v1/ai/tasks` checks every task it receives, also unchanged ones. Clients should send only the changed tasks, with provider IDs as numbers.
- There is no fallback to a second provider when one fails, as that would send data somewhere the user didn't choose.
- The processing history (`ai_chat_history`) records the prompt and response of each step, but not the provider used. Telescope's client requests show it.

### Step context

`AiPromptBuilder::STEP_CONTEXT` defines what each step is told besides its own input, the same for every provider. `ProcessDocumentService` hands all it knows to every step, and `renderContext()` filters it.

| Step | Own input | Context |
|---|---|---|
| Extract data | Document text | Document language, hints, note |
| Match records | Name to match, candidate list | Transaction type, document kind, currency, extracted payee, accounts and investment, hints, note |
| Match categories | Line items with learned categories, category list, matching mode | Document language, transaction type, extracted payee, hints, note |
| Read images, suggest import profile | Image, or CSV sample | None |

Document text, amounts, earlier prompts and another step's lists are never passed on. Values extracted from the document are put on one line, so that they can't pose as instructions.

### Tests

- `tests/Feature/AiProvidersApiTest.php`, `AiProviderConfigApiControllerTest.php` (deprecated routes), `AiProviderConfigRequestTest.php`: provider API, default and stored key rules
- `tests/Feature/AiTaskAssignmentTest.php`: resolver, task API, each step reaching its provider, strict image reading
- `tests/Feature/AiStepContextTest.php`, `tests/Unit/Services/AiPromptBuilderTest.php`: what each prompt contains
- `tests/Feature/AiPrismResponseHandlingTest.php`, `AiOpenAiCompatibleProviderTest.php`: refusals, JSON mode, custom endpoints
- `resources/js/user/aiProviders.test.js`: frontend helpers
- `tests/PEST/Pages/User/AiProviderSettingsTest.php`: add, edit, assign and delete in the browser

## Prompt Engineering (based on existing patterns)

Documents are processed in separate requests, each with the provider of its task:

1. **Main extraction prompt:** Extract transaction type, account, payee, date, amount, currency, and line items from document
2. **Account matching prompt:** Match extracted account name against user's account list (ID: Name|Alias format)
3. **Payee matching prompt:** Match extracted payee against user's payee list (ID: Name format)
4. **Investment matching prompt:** (if investment type) Match against user's investments (ID: Name|Code|ISIN format)
5. **Category matching prompt:** Batch match all line item descriptions against:
   - User's category learning data (past item descriptions with usage counts)
   - User's active categories (full list with parent/child hierarchy)

**IMPORTANT:** line item matching is only needed for withdrawals and deposits, not for transfers or investment transactions.
After payee matching, backend processing resolves category usage from shared payee-stats logic (the same logic powering `GET /api/v1/payees/{accountEntity}/category-stats`). If only one category is present in the 6-month stats, category matching is skipped and that category is assigned to the entire amount as one line item.

Extraction and category matching require JSON responses with strict schemas; account, payee and investment matching return only an ID or N/A.

### AI Hints

User-defined guidelines for recurring document patterns (e.g. bank notification emails that must always map to a specific transfer), sent with the **extraction, record matching and category matching prompts**. Hints do not push the account/payee lists into the first prompt. Matches made without AI skip hints.

- **Model:** `AiHint` (`ai_hints` table): `name`, `trigger_text` (nullable), `hint`, `active`; user-owned (`AiHintPolicy`, `ModelOwnedByUserTrait`; `user_id` is never client-writable).
- **Selection:** `AiHintService::hintsForText()` returns the user's active hints (ordered by id) whose `trigger_text` occurs in the extracted document text (plain, case-insensitive substring - deliberately not a regex, see the ReDoS note for import profiles), or that have no trigger text (always sent). They are selected once per document, and the same set goes to every step. The matching steps don't see the document text, so a condition about that text only works as a trigger text.
- **Tokens:** `{account:ID}` and `{payee:ID}` inside `hint` are replaced with the current `AccountEntity` name when the prompt is built (`AiHintService::render()`), so renames don't stale a hint. Tokens for a missing entity, or one owned by another user, stay as typed. No token validation on save and no UI support for inserting tokens: it is an intentionally undocumented-in-UI feature; users type the tokens manually.
- **Prompt:** `AiPromptBuilder::renderContext()` adds a "USER-DEFINED PATTERNS" block before the user's note. No matching hints = no block.
- **Wiring:** `ProcessDocumentService::process()` loads the hints for `$document->user` into the context passed to every step.
- **API:** `GET|POST /api/v1/ai-hints`, `GET|PATCH|DELETE /api/v1/ai-hints/{aiHint}` (`AiHintApiController`; `abilities:read` for index/show, `abilities:write` for store/update/destroy; covered in `ApiAbilityEnforcementTest`). Validation (`AiHintRequest`): `name` and `hint` required (`hint` max 500 characters, with a live counter under the textarea in `AiHintForm.vue`), `trigger_text` optional, `active` boolean.
- **UI:** `/ai-hints` (`ai-hints.index`, nav entry under Learned categories, shown when an AI provider is configured; breadcrumb in `routes/breadcrumbs.php`). Vue island like the payee/category-learning pages: DataTable with active filter and search, clickable active icon (toggles via PATCH), and `AiHintForm.vue` on the shared `FormModal` (Cancel button, discard-changes confirmation on dirty close via Cancel/X/Esc/backdrop). Onboarding topic `AiHints` (guided-tour step in `OnboardingApiController`). Entry: `resources/js/ai-hints/index.js`.
- **Tests:** `tests/Feature/AiHintTest.php`.

### Required Composer Dependencies

**PDF Processing:**

- `"smalot/pdfparser": "^2.0"` - Extract text from PDF files

**Image Processing:**

- `"intervention/image": "^3.11"` - Image resizing for Vision AI

**AI Integration:**

- `"prism-php/prism": "^0.104"` - Unified AI provider abstraction

**Text Similarity:**

- `"edgaras/strsim": "^1.1"` - Calculate similarity scores for asset and category matching

**OCR:**

- Tesseract OCR: No Composer package needed, uses command-line binary via Symfony Process

## Category Learning Management UI

### Feature Summary

Add a user-facing management UI for learned item-to-category mappings so users can review, clean up, and safely disable stale mappings. This extends the existing category-learning system from write-only behavior (learn on finalize) to full lifecycle management.

### Goals / Non-Goals

- Goals:
  - Show the authenticated user's category-learning mappings in a searchable, paginated list.
  - Support safe cleanup actions: soft archive/unarchive and hard delete.
  - Support controlled maintenance actions: edit, manual add, merge.
  - Integrate management entry points into existing category-management UX.
  - Keep AI processing resilient by ignoring archived/deleted mappings immediately.
- Non-Goals:
  - No global/admin cross-user management.
  - No AI prompt redesign beyond excluding archived mappings.
  - No bulk import/export in this phase.

### Assumptions

- Category learning rows are user-scoped (directly or by resolvable ownership path via category).
- Existing `CategoryLearningService` remains the source of normalization and upsert behavior.
- Soft archive is preferred for reversible cleanup; hard delete remains available for permanent removal.
- `usage_count` is system-managed and not directly editable by users.
- This management feature belongs to category management, not the AI document list or review screen.

### Explicit Behavioral Decisions

- Archive semantics:
  - Yes. Archived learnings are completely ignored during AI processing.
  - This includes exact local matching and AI prompt context payload generation.
  - Archive/unarchive takes effect immediately for new processing work.
- Re-learning an archived mapping:
  - If finalization tries to store a learning where an archived row already exists for the same normalized description and same category (same user scope), the system revives that row instead of creating a duplicate.
  - Revive means `active = true`; usage handling follows normal learning rules.
- Editing:
  - UI allows editing of `item_description` and `category_id` only.
  - `usage_count`, timestamps, and lifecycle metadata are read-only.
  - Server re-normalizes on save and enforces uniqueness constraints.
- Manual add:
  - UI allows manually adding learnings.
  - New manual rows are created as active with `usage_count = 0`.
  - If manual add matches an archived row key, backend should revive that row instead of creating a duplicate.
- Merge:
  - UI supports merge for cleanup/deduplication.
  - Benefit: reduce duplicate rows and consolidate evidence by summing `usage_count` into one surviving row.
  - Merge is constrained to safe cases (same normalized key and same category) to avoid semantic data loss.

### Placement in Product / Navigation

- Add a new section under category management, reachable from the categories area:
  - Primary entry: Category management page adds a `Learned Mappings` tab or sub-section.
  - Secondary entry: optional quick link from `/user/ai-settings` to category management `Learned Mappings` anchor/tab.
- Keep this feature out of `/ai-documents` list and `/ai-documents/{id}` to avoid mixing review flow with data-maintenance flow.

### Backend Scope (Laravel)

- Models:
  - Extend `CategoryLearning` with lifecycle field:
    - `active` (boolean, default true, indexed)
  - Keep existing fields (`item_description`, `category_id`, `usage_count`) unchanged.
- Migrations:
  - Add `active` column to `category_learning` table.
  - Add composite index to support UI filters and prompt fetches efficiently:
    - `(category_id, active)` and/or ownership + `active` depending on current schema.
  - Optional: backfill `active = true` for existing rows (implicit default behavior).
- Controllers / APIs:
  - New `CategoryLearningApiController` endpoints (under `/api/v1`):
    - `POST /api/v1/category-learning`
      - manually create mapping (`item_description`, `category_id`)
    - `GET /api/v1/category-learning`
      - list with filters: `search`, `category_id`, `status=active|archived|all`, `min_usage_count`, `sort`, `page`, `per_page`
    - `PATCH /api/v1/category-learning/{id}`
      - edit mapping (`item_description`, `category_id`)
    - `POST /api/v1/category-learning/{id}/archive`
      - archives a mapping (idempotent)
    - `POST /api/v1/category-learning/{id}/unarchive`
      - restores archived mapping (idempotent)
    - `DELETE /api/v1/category-learning/{id}`
      - permanently deletes one mapping
    - `POST /api/v1/category-learning/merge`
      - merge selected mappings into one target mapping
    - `POST /api/v1/category-learning/bulk-archive`
      - archives selected IDs
    - `POST /api/v1/category-learning/bulk-delete`
      - deletes selected IDs with confirmation payload
  - Optional UX helper endpoint:
    - `GET /api/v1/category-learning/stats`
      - returns counts by status and top categories for filter chips.
- Services / Jobs:
  - Introduce `CategoryLearningManagementService`:
    - Applies create/edit/archive/unarchive/delete/merge operations with ownership checks.
    - Performs conflict-safe normalization checks (prevent duplicate active mapping collisions for same normalized description + category rule, if required).
    - Implements revive-on-relearn behavior for archived duplicates.
    - Implements merge behavior with deterministic target selection and `usage_count` summation.
    - Emits lightweight domain events for audit/telemetry hooks.
  - Update `CategoryLearningService` read paths:
    - Ensure AI prompt context queries include only active (`active = true`) mappings.
    - Ensure lookup for exact local matching ignores inactive rows.
    - Ensure write path revives inactive exact matches before any insert.
- Policies / Auth:
  - Add `CategoryLearningPolicy`:
    - User can list/manage only own mappings.
    - No cross-user access via guessed IDs.
  - Use policy checks in all controller methods.
- Events / Notifications:
  - Optional internal events (no user email required):
    - `CategoryLearningArchived`, `CategoryLearningUnarchived`, `CategoryLearningDeleted`.
  - No queue requirement for MVP scale; synchronous controller actions are acceptable.

### Frontend Scope (Vue + Bootstrap)

- Pages / Routes:
  - Reuse existing category management route/page; add `Learned Mappings` tab/panel.
  - Optional deep-link query param for direct opening (e.g. `?tab=learned-mappings`).
- Components:
  - `CategoryLearningTable`:
    - columns: item description, category, usage count, status, last updated, actions
    - server-driven pagination/sorting/filtering
  - `CategoryLearningFilters`:
    - search input, category dropdown, status dropdown, usage-count threshold
  - `CategoryLearningRowActions`:
    - edit, archive/unarchive, delete with confirm modal
  - `CategoryLearningBulkActionsBar`:
    - multi-select + bulk archive/delete/merge
  - `CategoryLearningUpsertModal`:
    - create/edit form (`item_description`, `category_id`)
  - `CategoryLearningMergeModal`:
    - choose target row, show merge preview (`source_count`, `usage_count_sum`), require confirmation
  - `CategoryLearningDeleteConfirmModal`:
    - explicit irreversible warning for hard delete
- State management:
  - Local page state (filters, pagination, selected rows, loading/error states).
  - Keep implementation aligned with existing table/data-fetch conventions used in YAFFA (DataTables pattern where applicable).
- API interactions:
  - Initial fetch on tab load.
  - Refetch after create/edit/archive/unarchive/delete/merge actions.
  - Optimistic UI optional for archive/unarchive; delete should prefer confirmed refresh.
- UX / validation rules:
  - Default view shows active mappings only.
  - Archived rows visually muted and read-only for edit actions except unarchive/delete.
  - Manual add is available via `Add learning` action.
  - Edit allows only learning text and category selection; usage count is read-only.
  - Merge action is available only for merge-eligible selections.
  - Deleting requires explicit confirmation dialog text.
  - Empty-state guidance should explain how mappings are learned (through AI document finalization).

### Data & API Design

- Entity:
  - CategoryLearning (managed lifecycle)
- Relationship:
  - belongs to Category; user ownership enforced through category ownership and/or explicit user scope.
- List response shape (high-level):
  - `data[]`: `{ id, item_description, category: { id, name }, usage_count, active, updated_at }`
  - `meta`: pagination + applied filters
- Mutation response shape:
  - Return updated row resource for create/edit/archive/unarchive.
  - Return success summary for delete/bulk/merge operations (including affected IDs and resulting target ID for merge).

### Processing Behavior Changes

- Archive semantics are strict: archived mappings are fully excluded from processing reads.
- Exact local category matching must query active mappings only.
- AI-assisted context generation must exclude archived mappings.
- If a mapping is deleted/archived, subsequent document processing must stop using it immediately (no cache staleness beyond normal request lifecycle).
- If a matching archived row exists during learning write-back, revive and reuse it.

### Corner Cases

- Archived duplicate exists and user triggers manual add with same key:
  - Expected behavior: revive archived row, do not create duplicate.
- Edit changes text to collide with another active row key:
  - Expected behavior: reject with validation error (422), prompt user to merge/archive instead.
- Merge selection contains rows with different normalized keys or different categories:
  - Expected behavior: reject merge (422) and show reason.
- Merge contains active and archived rows (same key/category):
  - Expected behavior: valid; resulting row is active, usage counts summed.
- Category becomes inactive or deleted:
  - Expected behavior: learning remains visible for audit/history but excluded from matching until category is valid again (or row is cleaned up).

### Test Strategy

- Backend tests:
  - Feature tests for list endpoint filters, pagination, and ownership isolation.
  - Feature tests for create/edit validation and ownership constraints.
  - Feature tests for archive/unarchive/delete (single + bulk).
  - Feature tests for merge success/failure and `usage_count` summation.
  - Policy tests for unauthorized access and cross-user ID attempts.
  - Service tests proving archived mappings are excluded from exact-match and AI-context retrieval.
  - Service tests for revive-on-relearn behavior.
- Frontend tests:
  - Component tests for filters, row actions, upsert modal, merge modal, and confirmation dialogs.
  - Integration test for tab load, server fetch, and post-action refresh.
- Edge cases:
  - Archive already archived row (idempotent success).
  - Unarchive active row (idempotent success).
  - Re-learn archived mapping during finalization (revive instead of duplicate).
  - Manual add matching archived mapping (revive path).
  - Delete non-existent row (404) and unauthorized row (403).
  - Category deleted/inactive while mapping exists.
- Negative paths:
  - Bulk operation with mixed owned/unowned IDs must be atomic and fail as a whole.
  - Merge attempt for incompatible rows must return 422.

### Risks / Open Questions

- Ownership model must be explicit in schema if currently only implicit through category relation.
- Hard-delete vs archive default action may affect user trust; UI copy must be clear.
- Large mapping tables may need query tuning and indexes validated on production-like datasets.
- Optional future enhancement: broader semantic merge tooling (fuzzy merge) may be valuable but is intentionally out of scope due higher risk.

### Acceptance Criteria

- Given a user with learned mappings, when they open category management and switch to `Learned Mappings`, then they see a paginated list with search and status filters.
- Given an active mapping, when the user archives it, then it is hidden from default active view and no longer used by processing.
- Given an archived mapping, when the user unarchives it, then it becomes active and eligible for future matching.
- Given a mapping, when the user deletes it and confirms, then it is permanently removed and cannot be returned by list API.
- Given an archived mapping and a new identical learning event, when finalization stores learning, then the archived row is revived and reused instead of creating a duplicate row.
- Given the user edits a learning, when they save, then only learning text and category can change and uniqueness validation is enforced.
- Given the user manually adds a learning, when save succeeds, then it is active and available for subsequent matching.
- Given merge-eligible learnings, when user confirms merge, then one target row remains and its usage count equals the sum of merged rows.
- Given user A and user B, when user A queries or mutates user B's mapping ID, then access is denied.
- Given archived mappings exist, when AI processing builds category-learning context, then archived mappings are excluded.
