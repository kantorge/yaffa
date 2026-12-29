# Multiple AI providers and task assignment — specification

Pre-implementation design. All phases are built. The as-built docs in `.ai/docs/features/ai-document-processing/` take precedence where they differ from this spec. Reviewed against `develop` at `7ea76281`.

## Context

YAFFA allows one AI provider per user, and every AI step uses it. This feature allows any number of providers (duplicates included) and adds a new concept: assigning a provider to a task. A user could read images locally, for example, and match categories with a cheap cloud model. It is also the base for later features such as statement parsing, portfolio analysis and chat.

How it works today:

- The one-provider limit exists only in code: `AiProviderConfigRequest::withValidator()` and `AiProviderConfigApiController::store()`. The database has no unique index.
- Two places pick the provider with `first()`: `ProcessDocumentService::process()` and `FileImportProfileApiController::suggest()`. Other uses only check that a provider exists, and can stay.
- One AI request extracts core values and line items together. Matching accounts, payees and investments, and matching categories, are already separate requests.
- With "prompt history" on (the default), each matching request replays all earlier prompts and responses, including the full document text. AI hints reach matching only through that replay.

## Decisions

1. **Default provider.** A user with providers has exactly one default, used by every unassigned task. The migration marks each user's existing provider as the default.
2. **Tasks are fixed by YAFFA** (enum `App\Enums\AiTask`). A future task is added only when its feature is built.

   | Task | Covers | Unassigned |
   |---|---|---|
   | `ocr` | Reading images | Automatic: Tesseract, then the default provider if it can read images |
   | `document_extraction` | Core values and line items, in one request as today | Default |
   | `record_matching` | Matching account, payee and investment | Default |
   | `category_matching` | Matching line items to categories | Default |
   | `import_profile_suggestion` | CSV profile suggestion | Default |

3. **OCR is automatic or strict.** Choosing Tesseract or a provider uses only that one. Choosing Tesseract guarantees that images are never sent to an AI provider (they stay on the server if Tesseract runs there).
4. **YAFFA defines what each step receives**, in one place, the same for every provider (see Step context). The user's prompt history setting is removed.
5. **AI hints go to all three document steps.** The user never picks a step.
6. **New `/ai/providers` routes; `/ai/config` stays**, deprecated.
7. **API keys are optional** for OpenAI-compatible servers only.
8. **Prism is upgraded** to 0.104 as part of this work.

## API contract

Fixed here so that backend and frontend can be built by different agents. Change it only by updating this section. All routes are under `/api/v1` and need the `settings` ability.

**Provider object**

```json
{
  "id": 12, "name": "Cheap OpenAI", "provider": "openai", "model": "gpt-5.6-luna",
  "base_url": null, "vision_enabled": false, "can_read_images": false,
  "is_default": false, "has_api_key": true, "tasks": ["category_matching"],
  "created_at": "…", "updated_at": "…"
}
```

`name` can be `null`; clients then show the provider's name and the model. The key is never returned.

| Route | Behavior |
|---|---|
| `GET /ai/providers` | Array of provider objects, `[]` if none |
| `POST /ai/providers` | Creates one; no limit on count or duplicates. `201` |
| `PATCH /ai/providers/{aiProviderConfig}` | `is_default: true` makes it the default; `false` is refused. Blank `api_key` keeps the stored key; `remove_api_key: true` deletes it (OpenAI-compatible only) |
| `DELETE /ai/providers/{aiProviderConfig}` | `204`. Its task assignments are removed. `409` with code `DEFAULT_PROVIDER_IN_USE` for the default while others exist |
| `POST /ai/providers/test` | Same fields as create, plus optional `config_id` (must be the user's own) to use its stored key |
| `GET /ai/tasks` | `[{"task": "ocr", "label": "…", "description": "…", "assignment": null}, …]` in processing order. `assignment` is `null`, `"tesseract"` or a provider id |
| `PATCH /ai/tasks` | `{"assignments": {"ocr": "tesseract", "category_matching": 12, "document_extraction": null}}`. Omitted tasks don't change. Returns the same list as `GET` |

In sandbox mode, every route that changes or tests something (old ones included) returns `403`; the `GET` routes still work.

Old routes: `GET /ai/config` returns the default provider, `POST` still refuses a second one, `PATCH`/`DELETE` work by id, and `test` with `__existing__` uses the default's key.

**Stored key rule** (all routes, old ones included): a stored key is used only if `provider` and `base_url` are unchanged. Otherwise a new key is required, or for OpenAI-compatible servers the old key is dropped. Today only the UI checks this, and only for `provider`, so a leaked settings token could send the key to any URL.

## Step context

One constant map in `AiPromptBuilder` (task to fields) and one method that renders the block. No step adds context on its own.

| Step | Receives | Hints |
|---|---|---|
| Extract data | Document text, document language, the user's note | Yes |
| Match records | Name to match and candidate list; transaction type, document kind, currency; extracted payee, account and investment; note | Yes |
| Match categories | Line items with learned categories, category list, matching mode, document language; transaction type, extracted payee; note | Yes |
| Read images, suggest CSV profile | Only their own input, as today | No |

- Never passed on: document text, amounts, earlier prompts and responses, another step's lists.
- Hints keep their model, form and trigger rule. They are selected once per document, against its text. The same set goes to all three steps, with the instruction: "Ignore patterns that don't concern this decision; choose only from the list provided." (The last part applies to the matching steps only.)
- Matches made without AI (certain matches, learned categories, the single-category payee shortcut) still skip hints.

## Phases

**Working rules for every agent**

- Work on `feat/ai-providers-and-tasks`. The whole feature is **one PR** to `develop`, opened after phase 5.
- Phases run in order, one agent at a time. Each starts from the previous phase's committed work and ends with its own commits and green checks.
- Read the root `CLAUDE.md`, this spec, and the role file named in the phase. Stay within the phase; report problems outside it instead of fixing them.
- Checks for every phase: affected tests, Pint and PHPStan for PHP, ESLint and an asset build for JS, and the translation check. Add new texts to all five languages in `/lang`.
- Never put details of real user data in commits, docs or the PR. Never edit `.env`.
- Finish with a short handoff: what was done, what differs from this spec (and update it), and what the next agent must know.

### Phase 0: Prism upgrade (done)

**Role:** `laravel-backend.agent.md`. **Depends on:** nothing.
**Files:** `composer.json`, `composer.lock`, `AiProviderConfig`, `AiStepGateway`, `OcrService`, `AiImportProfileSuggestionService`, `AiProviderConfigApiController::test()`.

- `"prism-php/prism": "^0.100"` becomes `"^0.104"`. Read the 0.101 to 0.104 release notes.
- Prism now uses `json_schema` for unknown model names, which many local servers can't handle. Call `usingStructuredMode(StructuredMode::Json)` for `openai_compatible` in both structured calls.
- Refusals and content filters no longer throw. Check `finishReason` and treat them as provider failures, so that a refusal is never stored as document text.

**Done when:** tests cover JSON mode and refusals; redirects are still refused and DNS pinning is still applied; a real request works for each hosted provider the owner has a key for. Gemini matters most, as its structured output field changed.

**As built:**

- `AiProviderConfig::prismStructuredMode()` returns the mode for every structured request. `AiProviderConfig::assertPrismResponseUsable()` must be called on every Prism response before its content is used.
- The finish reason check accepts only `stop` and `length` instead of listing the bad reasons. This matches what Prism enforced before 0.101, and also covers unknown and future reasons.
- Prism now sends `json_schema` for the `gpt-5.6-*` models, which used JSON mode before. Document steps use it in strict mode, as `gpt-4o` already did.
- A real request was run for Gemini only (image reading, extraction, matching, categories, CSV profile, connection test). OpenAI and Anthropic are covered by faked HTTP responses.
- An image that the provider refuses to read is only logged, like any other OCR error, until phase 2 makes strict failures visible.

### Phase 1: Multiple providers (done)

**Role:** `laravel-backend.agent.md`. **Depends on:** phase 0.
**Files:** migration, `AiProviderConfig`, its factory, request, resource and controller, `routes/api.php`, `OcrService`.

- **Migration** on `ai_provider_configs`:
  - `name`, nullable string.
  - `is_default`, boolean, default false. **Set it to true on every user's existing provider.** If a user somehow has several, mark only the lowest `id`, the one used today.
  - `api_key` becomes nullable. `down()` must handle rows without a key.
- **Model:** a `creating` hook makes a user's first provider the default (this also covers `ResetDemoDatabase`). `makeDefault()` switches it in a transaction that locks the user row. `canReadImages()` replaces `OcrService::modelSupportsVision()` and includes `vision_enabled`.
- **API:** the provider routes of the contract, on the existing controller and request class. Return `tasks` as `[]` until phase 2. The one-provider rule stays only for the old `POST /ai/config`. Mark old routes deprecated in their API docs.
- **Optional key:** no 10-character minimum for OpenAI-compatible servers. `buildPrismConfig()` must always pass `api_key`, as an empty string if there is none. Prism fills missing values from its own config, so leaving it out would send the operator's `OPENAI_API_KEY` to the user's URL. For the same reason, pass `organization` and `project` as `null` for this provider type.

**Done when:** tests cover identical providers, the default rules, the `409`, foreign `config_id`, the stored key rule, old routes, and the migration (existing provider becomes default, key unchanged). A keyless provider sends no `Authorization` header even with an operator key configured. `ApiAbilityEnforcementTest` includes the new routes. `test_update_changes_provider_and_model` is changed to send a new key.

**As built:**

- `PATCH /ai/providers/{id}` is partial: `{"is_default": true}` alone is valid. `model` and `base_url` are kept only if `provider` doesn't change. The old `PATCH /ai/config/{id}` still needs `provider` and `model`.
- `AiProviderConfigRequest` is the only place that decides which key applies (`newApiKey()`, `usesStoredApiKey()`, `effectiveApiKey()`). A new key sent together with `remove_api_key: true` replaces the stored one.
- To test an edited provider without its stored key (for example with "Remove stored key" ticked), send no `config_id`.
- `User::defaultAiProviderConfig()` is the default. `AiProviderConfig::lockForUser()` must be called before changing a user's set of providers.

### Phase 2: Task assignment (done)

**Role:** `laravel-backend.agent.md`. **Depends on:** phase 1.
**Files:** migration, `AiTask`, `AiTaskAssignment`, `AiTaskProviderResolver`, `AiTaskApiController`, `AiTaskRequest`, `routes/api.php`, `ProcessDocumentService`, `OcrService`, `TextExtractionService`, `FileImportProfileApiController`.

- **Table `ai_task_assignments`:** `user_id` (FK, cascade), `task`, `ai_provider_config_id` (nullable FK, cascade), unique on `user_id, task`. No row means unassigned. A row with `NULL` means Tesseract, valid only for `ocr`; because deletion cascades, a deleted provider can never leave a `NULL` behind.
- **`AiTaskProviderResolver`** is the only place that picks a provider: `providerFor(User, AiTask)`, plus one method for the OCR choice (Tesseract allowed or not, vision provider or none). CSV profile suggestion uses it too.
- **API:** the task routes, and real `tasks` values on providers. Validate that providers are the user's own, `ocr` providers can read images, and `tesseract` is used only for `ocr` and only when available.
- **Processing:** resolve the three document providers and check their models before starting. Pass each step its own: `extractTransactionData()`; `matchAccount()`, `matchPayee()`, `matchInvestment()`; and `buildTransactionData()`, which uses it only for categories.
- **OCR:** add `allowTesseract` (default `true`) to `OcrService::extract()` and `TextExtractionService::extractFromFile()`. A failed strict choice fails the document with a message naming the engine; today such errors are only logged.

**Done when:** tests cover the resolver (unassigned, assigned, Tesseract, provider deleted), task validation, each step reaching its provider, and strict OCR never calling the other engine. The new controller is in `ApiAbilityEnforcementTest`. Without assignments, existing processing tests pass unchanged.

**As built:**

- `AiTaskProviderResolver::ocrChoice()` returns whether Tesseract is allowed and which provider may read images. `providerFor()` refuses the `ocr` task, so nothing can bypass a "Tesseract only" choice by mistake.
- When image reading is automatic, the default provider is always returned; `OcrService` checks whether it can read images.
- `PATCH /ai/tasks` checks every task it receives, also unchanged ones. Send only the changed tasks, or saving fails while an assigned Tesseract is down. Provider IDs must be numbers, not strings.
- A failed "Tesseract only" document, and one without any usable OCR, now also names the cause instead of the generic message.
- The processing history doesn't record which provider a step used. Phase 5 can check it in Telescope, or this must be added.

### Phase 3: Step context and hints (done)

**Role:** `laravel-backend.agent.md`. **Depends on:** phase 2.
**Files:** `AiPromptBuilder`, `AiStepGateway`, `ProcessDocumentService`, `ProcessingHistoryRecorder`, `AiUserSettings` with its resolver, request, resource and factory, migration.

- Implement the Step context section.
- Accept a matched account, payee or investment ID only if it was in the candidate list sent. Today any number is taken, and hints make a wrong one more likely.
- Remove `buildPromptMessageChain()`, the replay code and the `include_in_prompt_history` flag. Keep recording `ai_chat_history` for the document viewer.
- Drop `prompt_chat_history_enabled` from the settings API and database (approved by the owner). `down()` restores the column with its default. The switch on the page is removed in phase 4; until then the API ignores it.

**Done when:** tests prove that each prompt has only its allowed fields, matching prompts never contain the document text, hints are in all three, and unlisted IDs are rejected. Results on synthetic receipts, bank notifications and an investment document are compared before and after with a real provider, and reported in the handoff. **This is the main quality risk**, and automated tests can't show it because they stub the AI.

**As built:**

- `AiPromptBuilder::STEP_CONTEXT` is the map and `renderContext()` the only renderer. `ProcessDocumentService` hands all it knows to every step, and the builder filters it. For transfers, "extracted account" means the source and the destination account.
- The document language and the user's note moved into this shared block in the extraction prompt too, with one wording for all steps.
- Extracted values are put on one line, so that a text from the document can't pose as an instruction.
- Compared with Gemini before and after, twice, on six synthetic documents (two receipts, a card notification, a receipt with a note, a transfer, an investment) and on one real image. All results were the same, except that a note naming the account is now followed in matching.
- Known limit, also present before: a hint whose condition is only in the document text ("orders shipped by courier are from…") can't be judged in the matching steps, which don't see that text. Hints with a trigger text are safer. Consider saying so on the AI hints page in phase 4.
- `prompt_chat_history_enabled` is gone from the API. It is ignored if sent.

### Phase 4: Settings page (done)

**Role:** `frontend.agent.md`. **Depends on:** the API contract; phases 1 to 3 to run against. No PHP changes, except the AI hints page text in Blade.
**Files:** `resources/js/user/`: `AiSettings.vue`, `AiProviderSettings.vue`, new `AiProviderForm.vue` and `AiTaskSettings.vue`, `AiBehaviorSettings.vue`; `resources/views/ai-hints/index.blade.php`.

Existing Bootstrap/CoreUI look and no new styles. The page's job is to show at a glance where data goes, so provider names appear in the task card and task names in the provider list.

```
+- AI providers -------------------- [+ Add provider] -+  +- AI tasks -------------------------------+
| Home server  [Default]                               |  | Processing documents                     |
| OpenAI-compatible, qwen3-vl                          |  |  1 Read images      [Automatic        v] |
|                     [Test connection] [Edit] [Delete]|  |  2 Extract data     [Default (Home…)  v] |
| (ok) Connection successful                           |  |  3 Match records    [Default (Home…)  v] |
|------------------------------------------------------|  |  4 Match categories [Cheap OpenAI     v] |
| Cheap OpenAI                                         |  | Importing files                          |
| OpenAI, gpt-5.6-luna                                 |  |    Suggest profile  [Default (Home…)  v] |
| Match categories                                     |  |                          [Save changes]  |
| [Set as default]    [Test connection] [Edit] [Delete]|  |                                          |
+------------------------------------------------------+  +------------------------------------------+
```

Side by side from `xl`, stacked below; Google Drive moves to its own row. The numbers show processing order, so the import task has none.

- **`AiProviderSettings.vue`** becomes the list, with loading, error and empty states. Keep the sandbox and "AI processing is off" notices.
- **Test connection** is on every row and in the form. The row button sends the saved values with `config_id`. Each row has its own spinner and inline result (`aria-live`).
- **`AiProviderForm.vue`** uses the shared `FormModal`, like `AiHintForm.vue`. It takes over the current fields and deprecated-model handling, and adds an optional name. Hosted providers need a new key when the provider changes. For OpenAI-compatible servers the key is labelled optional, with "Remove stored key" if one is saved.
- **`AiTaskSettings.vue`** has one select per task with help text. "Default (…)" names the actual provider. OCR lists Automatic, Tesseract (disabled with the reason if unavailable) and providers that can read images. Warn if an assigned provider can no longer read images or its model is gone. Without providers, point to "Add provider".
- **Delete** uses `confirmDelete()` and names the effect: "Match categories will use the default provider, Home server." For OCR it says Automatic. The default's delete button is disabled with the reason while others exist.
- **`AiSettings.vue`** refreshes one card when the other saves.
- Remove the "Prompt context" switch from `AiBehaviorSettings.vue`. Update the AI hints page, which says hints are used only for extraction.

**Done when:** adding, editing, testing, assigning and deleting work in both themes, light and dark, at phone width, and by keyboard.

**As built:**

- `AiSettings.vue` loads the providers and the tasks and passes both to the two cards, as each shows data of the other. A card emits `reload` after a change. Unsaved task choices survive a reload, unless their provider was deleted.
- `aiProviders.js` holds the shared helpers (labels, model availability, connection test, merging of task choices), with tests in `aiProviders.test.js`.
- The Automatic option names what it uses now, for example "Automatic (Tesseract, then Home server)", because it can send images to the default provider. A warning is shown if nothing can read images.
- The model warning also covers the default provider of unassigned tasks, and is shown in the provider list too.
- The reason for the disabled delete button is a tooltip on its focusable wrapper, as a disabled button gets no hover or focus. The card titles have no help popovers.
- The guided tour text of the AI hints page (`resources/js/ai-hints/index.js`) was changed together with the Blade text.
- For the browser tests: the cards are `#aiProviderSettings` and `#aiTaskSettings`, the form is `#aiProviderModal`, the selects are `#ai-task-{task}`, and the buttons have `dusk` attributes.
- `AiProviderSettingsTest` (Dusk) fails from this phase on, as its form is gone. Phase 5 deletes it.

### Phase 5: Browser tests, docs and final check (done)

**Role:** `testing.agent.md`, then `documentation.agent.md`. **Depends on:** all other phases.

- Add a Pest browser test in `tests/PEST/Pages/` for add, edit, assign and delete. Delete the Dusk `AiProviderSettingsTest`, whose form no longer exists.
- `UPGRADE.md`: new and deprecated routes, the stored key rule, the removed setting and API field, matching no longer seeing the full document.
- Update `.ai/docs/features/ai-document-processing/` and the import and API permission docs. Add to `CLAUDE.md`: providers are picked only through `AiTaskProviderResolver`, and step context only in `AiPromptBuilder`.
- Run migrations, roll back, and migrate again.
- With two providers, process a synthetic receipt image and confirm in the processing history and Telescope that each step used the assigned one. Repeat with Tesseract only, and with a local server without a key.
- Ask the owner before running the full suite and before opening the PR. Remind them that the non-English texts need native review; keep that reminder out of the PR.

**As built:**

- The browser test is `tests/PEST/Pages/User/AiProviderSettingsTest.php`. It also covers a failed connection test and a rejected key, which the deleted Dusk test covered.
- Migrations were rolled back and run again on the test database, with a user who had several providers and one without a key.
- An image was processed with two Gemini models as the two providers, in both combinations. The processing history and Telescope showed that each step used the assigned one. OpenAI and Anthropic were not checked with a successful real request.
- With Tesseract only, no image was sent to a provider, and the document failed when Tesseract was unavailable.
- The local server without a key was a stub that speaks the Responses API, not a real model. It got no `Authorization` header, although an operator key was set.
- The processing history still doesn't record the provider of a step; Telescope shows it.

## Assessed and postponed

**Laravel AI SDK.** Migrate separately, before the AI chat. It is stable (1.0 on 2026-09-23) and brings agents, tools, MCP support and a Chat Completions driver that works with more local servers. The open problem is that its HTTP client offers no documented way to refuse redirects or pin DNS for user-supplied URLs, so it probably needs a custom driver; prove that first. Tables, API and UI here don't depend on Prism.

**User-defined agents.** Not now. Each task already is an agent in effect: YAFFA owns the instructions and format, the user picks the model. Specially trained models work through "OpenAI-compatible". Custom prompts could break the JSON that later steps and auto-recording rely on. Agents become useful with chat and portfolio analysis, and would still get their provider from `AiTaskProviderResolver`.

**Fallback to a second provider on failure.** Not included, as it would send data somewhere the user didn't choose.
