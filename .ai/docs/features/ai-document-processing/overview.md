# AI Document Processing (MVP)

## Feature Summary

AI Document Processing helps users turn receipts, invoices, email confirmations, and imported files into draft transactions with much less manual typing. It supports YAFFA’s product philosophy by assisting with entry and categorization while keeping the user in control of final approval.

**Current Implementation Status:** This feature is **MVP complete**. Core document intake, draft creation, review, finalization, learning, and notification flows are available.

## Target User

- Primary: Intermediate or advanced YAFFA users who regularly record expenses and want to reduce repetitive receipt entry without giving up review control.
- Secondary: Self-hosting and privacy-conscious users who want optional AI assistance for document-based transaction capture.

## User Problem

- Manually typing transactions from receipts, invoices, and email confirmations takes time.
- Multi-item purchases are tedious to split and categorize consistently.
- Important proof documents can be lost after the transaction is entered.
- Users want automation support without turning budgeting into a “black box”.

## User Value / Benefit

- Reduces manual transaction entry from a full copy-and-type task to a review-and-confirm step.
- Keeps the human decision in the loop so users still understand what enters their financial history.
- Makes categorization more consistent over time by reusing prior decisions.
- Connects the final transaction back to its source document for later review and trust.

#### Functional Benefits

- Upload documents from multiple sources and receive a prepared draft transaction.
- Review extracted payee, date, amount, and item-level suggestions before saving.
- Receive warnings about likely duplicate transactions before finalizing.
- Reprocess failed documents instead of starting over.

#### Conceptual Benefits

- Helps users maintain financial awareness instead of fully delegating transaction entry.
- Preserves an audit trail between real-world evidence and recorded financial activity.
- Reinforces consistent categorization, which supports reporting, budgeting, and long-term planning.

## Goals / Non-Goals

### Goals

- Help users turn everyday financial documents into reviewable transaction drafts.
- Support receipt item breakdown when it adds budgeting value.
- Learn from accepted categorizations to reduce repeat work.
- Support optional background importing from email and Google Drive.
- Keep the workflow user-controlled, review-first, and suitable for self-hosted finance tracking.

### Non-Goals

- Full bank-statement or multi-transaction import from a single document.
- Fully automatic posting without user review.
- Replacing the existing transaction editing experience with a new standalone finance workflow.
- Acting as a generic file-storage or notification platform.

## Inputs

- Manually uploaded receipts, invoices, screenshots, PDFs, or text files
- Email-based purchase confirmations and receipts
- Files imported from a user-configured Google Drive folder
- Optional user guidance through a custom prompt
- Optional saved AI hints (per-user guidelines applied to recurring document patterns)
- One or more AI providers, and optionally the choice of which provider does which task

## Outputs

- A draft transaction prepared for user review
- Suggested payee, amounts, date, accounts, and categories
- Duplicate warnings before save
- A finalized transaction linked back to the original document
- Email feedback when processing succeeds or fails

## Domain Concepts Used

- AI document: a submitted source document waiting for review or already finalized
- Draft transaction: a prefilled transaction that still requires user confirmation
- AI provider: an AI service and model the user has set up, with their own API key. One of them is the default
- AI task: a step that YAFFA hands to an AI, such as reading images or matching categories. YAFFA defines the tasks, the user can choose the provider of each
- AI hint: a saved, user-written guideline sent with the extraction and matching prompts when its trigger text appears in the document
- Category learning: reuse of previously accepted category choices for similar items
- Source link: the connection between the stored document and the saved transaction

## Core Logic / Rules

- One submission produces one reviewable draft transaction in the MVP.
- If the user sets a retention period in the AI settings, finalized, automatically recorded, duplicate and dismissed documents (with their stored files and received emails) are deleted automatically after it; their transactions stay. Documents in any other status are never deleted automatically, the user is reminded by email instead.
- Users do not directly switch document status; statuses change through processing, review, reprocessing, and finalization.
- A failed document cannot be finalized as-is; it must be reprocessed or handled separately.
- A task without a provider of its own uses the default provider. This lets users keep sensitive steps on their own server, or use a cheaper model for simple steps.
- Images are read by Tesseract first, then by the default provider. If the user chooses one engine for this task, only that one is used, and the document fails if it fails. Choosing Tesseract therefore guarantees that images are never sent to an AI provider. They stay on the server as long as Tesseract itself runs there: with `TESSERACT_MODE=http`, they are sent to `TESSERACT_HTTP_HOST`. An AI provider that finds no text in an image has not failed: the image is skipped, and the document fails only if none of its files has any text.
- Matching steps never see the full document or its amounts, only what they need to decide.
- AI suggestions assist the user, but the final transaction is only created after human review and save.
- Learning improves from accepted outcomes, not from unreviewed guesses.

## User Flow

1. The user uploads a document, forwards an email, or enables Google Drive import.
2. YAFFA processes the document in the background and prepares a draft.
3. The user opens the review screen and checks the extracted details.
4. The user edits any fields, confirms or rejects suggestions, and reviews duplicate warnings.
5. The user saves the transaction, and the document is marked as finalized.

## Frontend Interaction

- A document list shows submitted and processed items.
- A review view lets the user inspect extracted details and launch the existing transaction form.
- The AI settings page lists the AI providers with the tasks assigned to them, next to a card that selects the provider of each task, so users can see where their data goes.
- AI-related settings are managed from a dedicated settings area, including Google Drive configuration with folder display names, post-import file disposition, a JSON key file upload shortcut, and a folder browser.
- The final save experience stays aligned with YAFFA’s existing transaction entry flow.

## Edge Cases / Constraints

- The MVP focuses on one transaction per submission, not full statements.
- Some documents may need manual correction if the source is ambiguous or low quality.
- Image-based documents depend on OCR or vision support being available.
- Email handling in the MVP focuses on the email body rather than attachments.
- Duplicate detection warns the user, but the user remains responsible for the final decision.

## Assumptions

- AI assistance is optional and user-controlled.
- Self-hosted users manage their own provider access, storage, and operational setup.
- Review-before-save remains a deliberate product choice, not a temporary limitation.
- Email remains the notification channel for completion and failure in the MVP.

## Related Documentation

- Technical reference: [TECHNICAL.md](TECHNICAL.md)
- Future work and backlog: [FUTURE-IMPROVEMENTS.md](FUTURE-IMPROVEMENTS.md)

## Confidence Level

High

## OpenAI-compatible provider

Provider key `openai_compatible` (`config/ai-documents.php`, `custom_models => true`) runs on Prism's `openai` driver with the per-config `ai_provider_configs.base_url` passed as `url` (`AiProviderConfig::prismProvider()` / `prismConfig()`). The model is free text and `vision_enabled` is user-controlled. The URL is validated with `PublicEndpointUrlValidator` on save and again at send time, when the connection is also pinned to the validated addresses (`prismClientOptions()`, required on every Prism request; redirects are disabled and unresolvable hosts are refused); private/loopback hosts are allowed only when the operator sets `AI_ALLOW_PRIVATE_ENDPOINTS` (`yaffa.ai_allow_private_endpoints`), and link-local/metadata ranges are always blocked. Structured requests always use Prism's JSON mode for this provider (`prismStructuredMode()`), because many servers can't handle `json_schema`.

## Refused and filtered responses

Prism returns refusals, content filter stops and unknown finish reasons as normal responses. Every Prism call must pass the finish reason to `AiProviderConfig::assertPrismResponseUsable()` before using the content: anything other than `stop` or `length` is a provider failure, so a refusal is never stored as document text.
