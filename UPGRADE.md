# Upgrade guide

This document describes the breaking changes of major versions, and also includes notable upgrade notes for changes within a major version when extra operator action is recommended.

Table of contents:

- [Upgrade within YAFFA 4.x](#upgrade-within-yaffa-4x)
- [Upgrade from YAFFA 3.x to 4.x](#upgrade-from-yaffa-3x-to-4x)
- [Upgrade within YAFFA 3.x](#upgrade-within-yaffa-3x)
- [Upgrade from YAFFA 2.x to 3.x](#upgrade-from-yaffa-2x-to-3x)
- [Upgrade from YAFFA 1.x to 2.x](#upgrade-from-yaffa-1x-to-2x)

## Upgrade within YAFFA 4.x

Most 4.x upgrades do not require any special manual steps beyond the usual application update procedure for your hosting option. Note the following changes that may need your attention:

### Background jobs: long jobs no longer run twice

A background job that ran for more than 90 seconds could be started a second time while it was still running. The limit is now 330 seconds, above the longest job. If you set `REDIS_QUEUE_RETRY_AFTER` or `DB_QUEUE_RETRY_AFTER` in your `.env`, remove it or use a value above 300.

- **Docker users:** job time limits now work in the image, and running jobs can finish when the container stops. Add these two lines to the `scheduler` service in your own copy of `docker-compose.yml`, otherwise running jobs are still interrupted. Stopping this container can then take up to 5.5 minutes while a long job is running.

  ```yaml
  stop_signal: SIGTERM
  stop_grace_period: 330s
  ```

- **Source code users:** run `php artisan config:cache` if you cache the configuration, then `php artisan queue:restart`.

### Investment prices: clear old update locks

If a background worker was killed while it updated an investment's price, that investment stayed locked and its price was never updated again. New locks expire after 330 seconds, but locks from before the upgrade never do. Clear them once, after stopping the old workers and before starting the new ones. The command prints the number of removed locks; 0 is fine.

Don't use `php artisan cache:clear --locks` for this: with the default Redis setup it also deletes all queued jobs.

- **Docker users**, in the directory of your `docker-compose.yml`:

  ```bash
  docker compose pull
  docker compose stop app scheduler
  docker compose exec redis redis-cli EVAL "local n = 0 for _, k in ipairs(redis.call('KEYS', ARGV[1])) do n = n + redis.call('DEL', k) end return n" 0 '*laravel-queue-overlap:*:investment-price:*'
  docker compose up -d
  ```

- **Source code users:** stop your queue workers, update the code as usual, run the command below, then start the workers. Add your Redis host, port, password (`-h`, `-p`, `-a`) and database number (`-n`, the value of `REDIS_DB`) if they differ from the defaults.

  ```bash
  redis-cli EVAL "local n = 0 for _, k in ipairs(redis.call('KEYS', ARGV[1])) do n = n + redis.call('DEL', k) end return n" 0 '*laravel-queue-overlap:*:investment-price:*'
  ```

### Investment transactions: summaries updated after a date or type change

Changing only the date or the type of an investment transaction did not update the account's monthly summaries until the nightly run. They are now updated right away. No action is needed.

### Account monthly summaries: rebuild after migrating (forecast, budget and recorded rows split by flow)

`php artisan migrate` adds a nullable `account_monthly_summaries.flow` column. Forecast and budget summary rows are now stored one row per flow (income, expense, transfer, investment) instead of one net row per month, and so are recorded (`fact`) rows: investment cash flow is split from income, expense and transfers. The opening balance row and investment value rows have no flow. The cash flow report sums every row, so its numbers don't change.

`php artisan migrate` also queues a recalculation of every user's summaries, so existing rows get their flow once a queue worker processes it (the Docker image starts one). No manual step is needed. If the queue was not reachable during the migration, the nightly run at 05:00 (needs the scheduler) does it, or run `php artisan app:cache:account-monthly-summaries`. While a rebuild started within the last hour is unfinished, the cash plan and the cash flow report with forecast wait for it: both endpoints return `result: busy`, and the cash plan page shows a loading card. If no such rebuild is running (it could not be queued, or is still unfinished after an hour) and rows from before the upgrade remain, the reports use those rows: they have no flow, so the cash plan can show a scheduled transfer as income or expense, and shows a note about it.

### Cash flow forecast: the current month counts only the unspent part of each budget

With forecast on, the cash flow report used to count the current month's budgets in full, even where part of them was already recorded. That spending was counted twice, so this month's predicted cash was too low. Now a budget counts only what is left of it this month: its amount minus what this month's recorded transactions have used up, never less than 0. Other months are unchanged.

Which transactions use up which budget follows the budget check's rule: a budget covers its own category and the subcategories without a budget of their own, and a budget for one account is used up before a budget without an account. Saving a transaction dated in the current month now also recalculates the affected budget summaries in the background.

The queued rebuild above also applies this change. While it is active, the report with forecast waits for it. The old figure for the current month is shown only if the rebuild is not active and has not completed.

### Development setup: Mailpit replaces MailHog

This affects only those who use the Laravel Sail development setup. The `mailhog` service in the root `docker-compose.yml` is now `mailpit`, with the same default ports (SMTP: 1025, dashboard: 8025).

- In your `.env`, change `MAIL_HOST=mailhog` to `MAIL_HOST=mailpit`. If you set `MAIL_URL`, it overrides `MAIL_HOST`, so change the host there too (for example `smtp://mailpit:1025`). If you set `FORWARD_MAILHOG_PORT` or `FORWARD_MAILHOG_DASHBOARD_PORT`, rename them to `FORWARD_MAILPIT_PORT` and `FORWARD_MAILPIT_DASHBOARD_PORT`.
- Run `vendor/bin/sail up -d --remove-orphans`, so that the old container is removed and its ports are free.
- Restart any running queue worker, then run `vendor/bin/sail artisan app:mail:preview` and check that the sample mails appear in the Mailpit dashboard. The command only runs with `APP_ENV=local`, `MAIL_MAILER=smtp` and `mailpit` as the mail host.

If you enabled the optional MailHog service in your own copy of `docker/docker-compose.yml`, it keeps working. The template now suggests Mailpit instead.

### Telescope: logs are recorded, fewer watchers run outside local development

If Telescope is enabled, it now records log messages of level `error` and above (change it with `TELESCOPE_LOG_LEVEL`). Outside of the `local` environment the batch, cache, client request, command, dump, gate, mail, model, notification, redis and view watchers are off by default, so monitoring a tag no longer shows these entry types. Set the matching `TELESCOPE_*_WATCHER=true` variable to turn one back on. Entries older than 7 days are now pruned even if Telescope is disabled, as long as the scheduler is running (with `RUNS_SCHEDULER=TRUE`).

### Telescope: Gemini and Anthropic API keys are now masked

If Telescope's client request watcher was on, Telescope could store users' Gemini and Anthropic API keys in plain text. The watcher is on by default with `APP_ENV=local`. In other environments it is off unless you set `TELESCOPE_CLIENT_REQUEST_WATCHER=true`, and its entries are stored only for monitored tags.

New entries mask these keys, but existing ones don't change. If you used this watcher, delete the old entries with `php artisan telescope:clear` (this deletes all Telescope entries), and consider replacing the affected Gemini and Anthropic keys.

### Investment price providers: API keys no longer appear in error messages

When a price request to Alpha Vantage failed, the error message contained the full URL, including the user's API key. The same applied to the Custom API provider if a key was part of its endpoint URL or query. These messages were written to the application log and to Telescope, and stored with the investment or the provider settings. New messages contain only the HTTP status or the connection error.

Existing messages are not changed. If such requests failed in the past, consider deleting old files in `storage/logs`, running `php artisan telescope:clear` and `php artisan queue:flush` (this deletes all failed jobs), and replacing the affected keys.

Messages are also stored in the database:

- With an investment: replaced or removed only by its next price update, so it stays if the investment is no longer updated.
- With the provider settings: shown on the settings page, and neither saving the settings, replacing the key nor using the page's test button removes it.

To clear both, run these queries:

```sql
UPDATE investments SET last_price_fetch_error_message = NULL WHERE last_price_fetch_error_message IS NOT NULL;
UPDATE investment_provider_configs SET last_error = NULL WHERE last_error IS NOT NULL;
```

### Transaction items can't exceed the transaction amount

Saving a withdrawal or deposit is now refused if its items add up to more than its amount, both on the form and through the API (`422`, error key `items`). No migration or action is needed, and existing data is not changed, but such a transaction must be corrected the next time it is edited. To find them, run this query:

```sql
SELECT t.id, t.date, d.amount_from, SUM(i.amount) AS allocated
FROM transactions t
JOIN transaction_details_standard d ON d.id = t.config_id AND t.config_type = 'standard'
JOIN transaction_items i ON i.transaction_id = t.id
WHERE t.transaction_type IN ('withdrawal', 'deposit')
GROUP BY t.id, t.date, d.amount_from
HAVING allocated > d.amount_from;
```

### Categories: one level of nesting is now enforced

YAFFA supports only one level of category nesting, but earlier versions allowed a category with subcategories to be given a parent. This is now refused. No migration or action is needed, and existing data is not changed.

If such a category already exists, you can't save any change to it until you choose "No parent category" for it. Moving its subcategories to another category also works, but only if its own parent is a top-level category. Its subcategories can't be saved either until you give them a top-level parent or "No parent category", or this category gets no parent. To find such categories, run this query:

```sql
SELECT c.id, c.name FROM categories c
WHERE c.parent_id IS NOT NULL
  AND EXISTS (SELECT 1 FROM categories child WHERE child.parent_id = c.id);
```

### AI: OpenAI-compatible providers (new `base_url` column)

- A new "OpenAI-compatible" AI provider lets users enter a custom base URL, API key and free-text model name (OpenRouter, LiteLLM, vLLM, Ollama, LM Studio, ...). Run `php artisan migrate`: it adds a nullable `ai_provider_configs.base_url` column. Existing configurations are unchanged.
- Custom endpoints must resolve to a public host by default. To allow private/LAN hosts (for example a local Ollama), set `AI_ALLOW_PRIVATE_ENDPOINTS=true`. This is an instance-wide operator setting; link-local and cloud-metadata addresses stay blocked either way. In Docker, `localhost` is the container itself: use the host's LAN IP or `host.docker.internal`.
- Structured output uses JSON mode for custom models, and Vision AI only works if the chosen model accepts images.

### AI document and Google Drive import emails

- **Source code users: run `php artisan view:clear` after upgrading.** The email templates changed, and without this Laravel can keep sending the old plain-text version of an email next to the new HTML one. The Docker image clears this cache on every start, so Docker users have nothing to do.
- Emails sent to a user as notifications, including password reset and Google Drive import emails, now use the language set in the user's profile instead of the app's default language.

### Currency ISO codes must be three letters

A currency's ISO code must now be exactly three letters (A–Z, saved in uppercase). Previously any three characters were accepted, but codes with digits or other characters could not be used to display amounts. Existing currencies are not changed, and their amounts are shown as a number followed by the code. To edit such a currency, change its ISO code to three letters first: the form refuses to save it otherwise.

### Dates in JSON keep the app timezone

If `APP_TIMEZONE` is not `UTC`, dates in API responses and in the data passed to the pages now keep the app timezone and its UTC offset (`2024-01-01T00:00:00.000000+01:00`) instead of being converted to UTC (`2023-12-31T23:00:00.000000Z`). This fixes dates shown a day early in every timezone ahead of UTC, for example transaction dates and the months of the budget chart. The moment in time is unchanged, so ISO 8601 parsers get the same value. With `APP_TIMEZONE=UTC` (the default) the output is unchanged.

### Docker users: smaller application image

The YAFFA image is now about a third of its previous size. No action is needed, unless you run `mysqldump`, `git` or `composer` inside the `app` container: these are no longer included. To back up the database, run `mysqldump` in the `db` container instead.

### Docker users: database image moves from MySQL 8.0 to 8.4

MySQL 8.0 reached end of life in April 2026 and no longer receives security fixes, so the packaged `docker-compose.yml` now uses `mysql:8.4` (LTS). **Pulling a new YAFFA image does not change your database: your stack stays on MySQL 8.0 until you update your own copy of `docker-compose.yml`** (or change the `db` service's `image` to `mysql:8.4`). The application works on both 8.0 and 8.4; 8.4 is the tested and recommended version.

- **The first start on 8.4 upgrades your data directory in place, and this cannot be rolled back.** Back up the `yaffa_db` volume (for example with `mysqldump`) before pulling the new compose file.
- Keep the existing named database volume so the new container reuses your data.
- MySQL 8.4 disables the `mysql_native_password` plugin by default. The standard setup is unaffected; if you created custom database accounts that use it, switch them to `caching_sha2_password`.
- If you run YAFFA without the Docker image, nothing changes: your existing MySQL 8.0 keeps working, but upgrading the database to 8.4 or later is recommended.

### Fast Transaction Entry: document statuses, reprocessing and retention

- **New document statuses** in `GET /api/v1/documents` (and `status` filters): `auto_recorded`, `duplicate`, `awaiting_itemization` and `dismissed`. API clients that switch over the status must handle them.
- **Reprocessing is restricted** to documents in `ready_for_review`, `processing_failed` and `dismissed`. Documents closed against a transaction (`finalized`, `auto_recorded`, `duplicate`) cannot be reprocessed.
- **Retention now covers every terminal status.** If a user has set a retention period, `finalized`, `auto_recorded`, `duplicate` and `dismissed` documents are all deleted after it (previously only finalized ones). The reminder email now concerns only the other, still open statuses.
- Auto-recording of documents is off by default and opt-in per user; nothing changes until a user enables it.

### Payee profiles and unique payee names

- **Run `php artisan app:payees:recalculate-profiles` once after upgrading** (or wait for the nightly run at 02:30, which needs the scheduler) to build the history profile of existing payees.
- **Payee names and aliases must now be unique per user once normalized** (accents, punctuation, numbers and company suffixes such as `Kft`, `Ltd`, `GmbH` are ignored, so `OMV 4471` and `omv` collide). Saving a payee with a new or changed name or alias that collides with another payee returns a 422 on `name` or `alias`. Existing data is not rejected: only changed values are checked.

### AI off now holds documents instead of rejecting uploads

When AI processing is off for a user, uploaded, emailed and imported documents are no longer refused. They are stored as `ready_for_processing` and wait; the scheduled processing skips them. Turning AI processing on later processes the waiting documents. No action is needed. Documents you do not want processed can be dismissed or deleted from the AI documents page, and a retention period (if set) does not delete them while they wait.

### Slimmer document list API response

`GET /api/v1/documents` now returns only what a list needs. `GET /api/v1/documents/{id}` is unchanged. The bundled frontend needs no action, but a custom API integration that reads the removed fields from the list must fetch the single document instead:

- **Removed from each document:** `ai_chat_history` and `google_drive_file_id`.
- **Reduced to a few fields:** `received_mail` (`id`, `subject`), `ai_document_files[]` (`id`, `ai_document_id`, `file_name`), `transaction` (`id`, `ai_document_id`), `origins[]` (no `decision_reason`).
- **`processed_transaction_data` items** no longer include `recommended_category_full_name`, `category_full_name` and `tags`. The stored `category_id`, `recommended_category_id` and `tag_ids` are unchanged.

### Mobile app support

- The Docker image now sets PHP `upload_max_filesize=20M` and `post_max_size=100M`. If you do not use the image, raise these PHP settings yourself, together with any change to `AI_DOCUMENT_MAX_FILE_SIZE_MB`. Reverse proxies need their own limit too (nginx: `client_max_body_size`).
- Phone uploads need `AI_DOCUMENT_ALLOWED_TYPES=jpg,jpeg,png,pdf` (the default is `txt`).

### AI document notes (`custom_prompt` renamed to `note`, limited to 500 characters)

The "Custom Processing Instructions" of an AI document are now called "Notes", and the `custom_prompt` field (database column and API) is renamed to `note`. Update any API integration that uses `custom_prompt`.

### Sentry support removed

The `sentry/sentry-laravel` package has been removed, so exceptions are no longer reported to Sentry. If you used it, error monitoring stops after the upgrade; errors are only written to the configured Laravel log channel. `SENTRY_LARAVEL_DSN` and `SENTRY_TRACES_SAMPLE_RATE` are no longer read and can be deleted from your `.env`.

## Upgrade from YAFFA 3.x to 4.x

This version removes the `budget` flag from `Transaction` and replaces it with a standalone `Budget` entity: a category-level spending/income target with no linked transaction. See [`.ai/docs/assets/budget/budget.md`](.ai/docs/assets/budget/budget.md) and [`.ai/docs/assets/transactions/schedules.md`](.ai/docs/assets/transactions/schedules.md) for the concept-level explanation.

A scheduled standard withdrawal/deposit's categorized items now always count toward category budget comparison - this used to require a separate `budget` flag on the transaction, which no longer exists and has no replacement opt-in/opt-out.

### Breaking Changes

- **`transactions.budget` column removed.** There is no replacement flag. A scheduled standard withdrawal/deposit with categorized items counts toward budget comparison automatically; a standalone target with no linked transaction is now a `Budget` row instead.
- **New standalone `Budget` entity and `budgets` table.** Existing transactions that were budget-only (`schedule = false, budget = true`, i.e. created via the old "Budget" checkbox with no schedule) are automatically converted to one `Budget` row per distinct category, then **hard-deleted** from `transactions` - this data migration has no downgrade path (see below).
- **`transaction_details_standard.account_from_id`/`account_to_id` are now `NOT NULL`.** These were only nullable to support the old budget-only transaction case; that case no longer exists after the conversion above.
- **API changes:**
    - `GET /api/v1/transactions/scheduled-items` — the `type` query parameter no longer accepts `budget`, `budget_only`, `both`, or `any`; only `schedule` and `none` remain meaningful. A new `includeBudgets=1` parameter merges standalone `Budget` rows into the response (used by the Schedules & Budgets report only).
    - `ReportApiController`'s budget-vs-actual chart endpoint response shape changed: each period entry now also includes a `budgetBreakdown` array listing the individual `Budget` rows (with `account_id`/`account_name`) that contributed to the total, and a `scheduleBreakdown` array for the schedule-derived side.
    - New CRUD endpoints: `GET/POST /api/v1/budgets`, `GET/PATCH/DELETE /api/v1/budgets/{budget}`.
- **UI change:** the "Budget" checkbox/section on the standard transaction form is removed. Standalone Budgets are created, edited, and deleted from the existing Schedules & Budgets report page (Reports → Schedules and Budgets) instead, alongside real schedules.
- **Schedule/Budget recurrence storage collapsed into a single `rrule` column.** `transaction_schedules.frequency`/`interval`/`count`/`end_date` (and, if present, `by_day`/`by_month`) are consolidated into one RFC 5545 RRULE string column (`rrule`) and the old columns are dropped. This runs automatically as part of the migration step below and needs no manual input — the request/response contract for schedules and budgets is unchanged (you still work with the same discrete frequency/interval/day/month fields in the UI and API; only the underlying storage changed). See below for the backup recommendation, since this conversion has no downgrade path once the old columns are dropped.
- **reCAPTCHA support removed.** The login, registration, and password reset forms no longer use reCAPTCHA, and `RECAPTCHA_SITE_KEY`/`RECAPTCHA_SECRET_KEY` are no longer read; you can delete them from your `.env`. If you expose a public instance, note that this bot protection is gone (login attempts remain rate limited, and users can now enable optional two-factor authentication, see below).
- If you have any custom integrations or scripts against the endpoints above, update them before upgrading.

### Automatic Cleanup of Old AI Documents

A daily scheduled task can now delete old **closed** (finalized, automatically recorded, duplicate or dismissed) AI documents, together with their stored files and received emails, to keep the database and storage from growing indefinitely. The transaction created from a document is kept.

- It is an **opt-in, per-user setting**: each user sets "Delete closed documents after (days)" in the "Document retention" section of their AI settings. Blank (the default) keeps everything, so nothing is deleted unless a user asks for it. There is no environment variable for it (the `AI_DOCUMENT_FILE_RETENTION_DAYS` variable that appeared in earlier example files never had an effect and is not read).
- Documents in any other status are never deleted. Users with such documents older than their retention period get one reminder email per day, linking to the filtered document list, until they finalize or delete them.
- The task runs on the container where `RUNS_SCHEDULER` is enabled, and needs a working queue worker and mail configuration for the reminders.
- **Google Drive imports:** if a Drive import has no post-import action (see the Google Drive settings), the imported files stay in the monitored folder. After their documents are deleted, a manual full sync can import those files again as duplicates. YAFFA shows a warning when a retention period is enabled in such a setup; configure a post-import action (move or rename processed files) first.
- Deleting an AI document, manually or by the cleanup, no longer deletes the transaction created from it (the foreign key is now `ON DELETE SET NULL`). Before this change, deleting a finalized document deleted its transaction as well.
- Documents created from pasted text stored an invalid file path, which a migration now repairs.
- Deleted documents cannot be restored. Back up before enabling it on an existing installation.
- The "Old AI document cleanup" action of the maintenance page deletes documents (not only files), following the same rules. It is disabled until a retention period is set.

### API Access Tokens & Two-Factor Authentication

This release adds two new opt-in security features, both managed from `/user/settings`:

- **Personal access tokens** — mint a scoped bearer token (`read`, `write`, and/or `settings`) for calling the `/api/v1/*` API outside the browser.
- **Two-factor authentication (TOTP)** — an optional second factor on top of your normal login.

Neither feature requires any action to upgrade, and neither is enabled by default. A few notes if you plan to use them:

- **Token abilities are enforced from day one.** A token scoped to `read` only will get a `403` on any action outside that scope — this isn't a narrowing of previously working access, since no earlier YAFFA version had a supported way to create or use a personal access token in the first place.
- **Exception:** if you previously used `php artisan tinker` (or similar direct DB/console access) to manually call `$user->createToken(...)` — an unsupported, undocumented path that happened to work because the underlying Sanctum table already existed — that token now has its `abilities` enforced like any other. Revoke it and re-create it from `/user/settings` so its scope matches what you actually intend to grant.
- New environment variables, both optional (see `.env.example` for defaults): `API_TOKEN_MAX_LIFETIME_DAYS` (maximum lifetime, in days, selectable when creating a token — default `365`) and `SCRAMBLE_PROD_AUTH` (controls who can view the auto-generated API docs at `/docs/api` outside the `local` environment — default `none`, i.e. hidden).

### API Response Precision (Decimal String Wire Format)

This release replaces float-based money/quantity arithmetic with exact decimal arithmetic (`brick/math`/`brick/money`) across transactions and investments, to eliminate float-precision drift in split/allocation totals, investment valuations, and monthly summary balances. As part of this, several `/api/v1/*` fields now serialize as **decimal strings instead of JSON numbers**:

- `transaction_items[].amount`
- `config.amount_from` / `config.amount_to`, and their computed `amount_from_base` / `amount_to_base` / `amount_in_base` counterparts (standard transactions)
- `config.price` / `config.commission` / `config.tax` / `config.dividend` / `config.quantity` (investment transactions)
- `investment_prices[].price`
- `accounts[].config.opening_balance`
- `accounts[].config.cash_band_min` / `accounts[].config.cash_band_max` (the cash plan's band; `null` when none is stored)
- `currency_rates[].rate`

**Action required if you have a custom API integration**: parse these fields as strings (e.g. into a decimal type) rather than assuming a JSON number. The bundled frontend already expects this format, so no action is needed there. Report endpoints (`/api/v1/reports/*`) are unaffected — they still return JSON numbers, since their aggregates are only converted to exact decimals internally and collapsed back to a float at the response boundary.

Two more precision-related changes, transparent to a normal upgrade:

- `transaction_details_investment.price` is widened from `DECIMAL(10,4)` to `DECIMAL(20,10)` by a new migration, matching `investment_prices.price`'s existing scale. This runs automatically with the rest of the migrations and is non-destructive.
- `ext-bcmath` is now a required PHP extension (declared in `composer.json`). It's already present in the Sail dev image; if you run PHP outside Sail/Docker, confirm it's compiled in before upgrading (`php -m | grep bcmath`) — it wasn't previously listed among YAFFA's required extensions.

**Action required if you have investment transactions predating a currency change on an account or investment**: an investment transaction's `price` (in the investment's currency) and its `commission`/`tax`/`dividend` (in the account's currency) are now combined with exact `Brick\Money\Money` arithmetic, which requires both sides to share a currency. New transactions are already prevented from mismatching (`TransactionRequest`'s account/investment currency check, and the currency-change confirmation now shown in the account/investment edit forms), but a transaction recorded _before_ either guard existed — back when the account or investment's currency was later changed — may still have a mismatched pair. For such a row, `cashflow_value` is now computed as `null` instead of throwing, and a `warning`-level log entry ("Investment transaction cash flow spans mismatched currencies (legacy data)") is written with the transaction ID. Search your logs for that message after upgrading, and manually correct the identified transactions (or the account/investment currency) to restore their cash-flow value.

### Payee and Category Detail Pages, Find Transactions Summary Change

Payees and categories now have detail pages (click a name in the payee or category list). No action is needed, but two things are visible to existing users:

- **Find transactions: "matching items only" now also applies to the Summary and Timeline tabs.** Previously only the category-aware tabs honoured it, so for split transactions the Summary and Timeline totals counted the whole transaction amount even with the option on. With the option on, they now count only the matching items, so these totals can be lower than before. Reports without the option, or without split transactions, are unchanged.
- **The setting "Default date range for account details" is now "Default date range for transaction history"** and also sets the initial date range on the payee and category pages. The stored value is unchanged. With "Don't load data by default", those pages load no transactions until a range is picked.

### Step-by-step Guide

#### 1. Upgrade to the latest YAFFA 3.x release

Before installing YAFFA 4.x, first update to the latest available YAFFA 3.x release (3.6.0 or later). This ensures the pre-upgrade safety check command described below is available in your existing installation.

#### 2. Run the pre-upgrade safety check command (optional but recommended)

Run the following command on your current YAFFA 3.x release before installing YAFFA 4.x:

```bash
php artisan app:check:budget-migration
```

This command is read-only and reports any pre-existing data it cannot safely convert:

- a budget-only transaction with zero transaction items
- a budget-only transaction where the only non-null account side is actually a payee, not a real account
- a transfer or investment transaction with a stray `budget = true` flag (should never happen, but was never enforced at the database level)
- a budget-only transaction whose currency doesn't match its linked account's current currency

The 4.x migration **refuses to run** while any of these are reported, to avoid silently dropping or misattributing data. If the command reports issues, resolve them (edit or delete the flagged transactions) and run it again until it succeeds.

**Note:** this command is removed again once you're on 4.x — once the conversion has run, the state it checks for can no longer occur.

#### 3. Backup your database

Before running any migrations, create a complete backup of your database. **`php artisan migrate:rollback` is not a way back to 3.x.** It restores the table structure but not the data, so a backup is your only way back if something goes wrong. Specifically, a rollback leaves you with:

- **Schedules without recurrence.** The old `frequency`, `interval`, `count`, `end_date`, `by_day`, and `by_month` columns are re-created empty (`frequency` is a blank string, `interval` defaults to `1`), and `rrule` is cleared. Every existing schedule loses its recurrence settings, and the 3.x application cannot use those rows.
- **No budget-only transactions.** The `transactions.budget` column comes back as `false` on every row, and the budget-only transactions that were converted into `Budget` rows (and hard-deleted) are not re-created. The `Budget` rows themselves are left in place, unused by 3.x.
- **Nullable accounts again**, on `transaction_details_standard.account_from_id`/`account_to_id`, which is the only part that is a true reversal.

Restore the database from the backup and reinstall the 3.x release instead.

```bash
# Example for MySQL/MariaDB
mysqldump -u username -p database_name > yaffa_backup_$(date +%Y%m%d).sql
```

See the [2.x to 3.x guide](#upgrade-from-yaffa-2x-to-3x) above for Docker-volume backup examples if you're running the packaged Docker setup.

#### 4. Install the new version and apply all changes

No new required environment variables are introduced by this upgrade. However, this release bumps the framework to Laravel 13, which changed the _default_ values used for `CACHE_PREFIX`, `REDIS_PREFIX`, and `SESSION_COOKIE` when those are left unset (the separator used to build them from `APP_NAME` changed from `_` to `-`, e.g. `yaffa_cache_` → `yaffa-cache-`). If your `.env` doesn't already set these explicitly, add them to pin the previous values and avoid orphaning existing cache/session/queue data on deploy:

```env
CACHE_PREFIX=yaffa_cache_
REDIS_PREFIX=yaffa_database_
SESSION_COOKIE=yaffa_session
```

(Substitute `yaffa` with the slug of your own `APP_NAME` if you've customized it.)

##### Docker users

```bash
docker compose pull
docker compose stop app scheduler
docker compose up -d db
docker compose up -d app scheduler
```

The container entrypoint automatically runs migrations, clears caches, and rebuilds assets on startup. Only the `app` container does this; the `scheduler` container waits for it to become healthy.

**`APP_KEY` no longer needs to be set manually.** If `APP_KEY` is empty, the container generates one on first boot and keeps it in the storage volume (`storage/app/.app_key`), so restarts and container re-creation keep using the same key. If you already have an `APP_KEY` in your `.env` or Compose environment, it keeps being used, so nothing changes for you. Do not delete the storage volume without also keeping a copy of the key, since the key protects sessions and encrypted data.

**Caddy reverse proxy is now a Compose profile.** `docker/docker-compose.yml`'s Caddy service is no longer a commented-out block you manually uncomment — it's gated behind the `https` Compose profile, started with `docker compose --profile https up -d`. If you previously uncommented the old Caddy block by hand, pulling the new `docker-compose.yml` will conflict with (or silently discard) that edit; re-apply your Caddyfile/domain setup and switch to the `--profile https` flag instead of a manual edit. If you run with this profile, also set `APP_PORT` in your `.env` (e.g. `APP_PORT=127.0.0.1:8080`) so the `app` service doesn't also try to bind host port 80 alongside Caddy — see the comments in `docker-compose.yml` for details.

##### Source code users

```bash
git pull
composer install
php artisan migrate
php artisan config:clear
php artisan cache:clear
php artisan view:clear
npm install && npm run build
```

The migration step will:

- Backfill `transaction_schedules.rrule` from every existing schedule's `frequency`/`interval`/`count`/`end_date`, then drop those columns. This step refuses to proceed if any row is somehow left without a resulting `rrule` value (should never happen — every combination the pre-upgrade UI could produce is representable).
- Create the new `budgets` table (using the same `rrule` storage).
- Convert every remaining budget-only transaction into `Budget` row(s) (one per distinct category, summing amounts within a category), carrying over its account (only if the non-null side is a real account, not a payee), transaction type, and recurrence settings — then hard-delete the source transaction. This step refuses to proceed if step 2's check would report any issue, even if you skipped running it manually.
- Drop the `transactions.budget` column.
- Make `transaction_details_standard.account_from_id`/`account_to_id` `NOT NULL`.
- Add missing unique keys and indexes for performance and data integrity. Before adding the unique keys to the tag pivot table (`transaction_items_tags`) and to the payee category preference table (`account_entity_category_preference`), any duplicate rows are removed automatically: for a tag attached to the same item more than once the oldest row is kept, and for a duplicated category preference the most recently saved one is kept. Duplicates only inflated tag counts or repeated a preference, so no manual step is needed. This runs on the same migration and is part of the backup recommendation.

**Note**: both the schedule recurrence backfill and the budget-to-`Budget` conversion are irreversible in practice once their respective old columns are dropped: rolling the migrations back does not restore the data (see step 3). Ensure you have a backup before proceeding.

#### 5. Review your converted Budgets (recommended)

After upgrading, open **Reports → Schedules and Budgets** and filter to "Budget" rows to review what was converted from your old budget-only transactions. Each converted `Budget` is account-scoped only if its original transaction had a real account attached; otherwise it's account-agnostic. No further action is required unless you want to adjust the converted targets.

## Upgrade within YAFFA 3.x

Most 3.x upgrades do not require any special manual steps beyond the usual application update procedure for your hosting option.

### Docker users switching from `mysql/mysql-server:8.0` to `mysql:8.0`

If the updated `docker-compose.yml` changes the database image from `mysql/mysql-server:8.0` to `mysql:8.0`, review the Docker notes in the 3.x upgrade section below before restarting the stack.

In particular:

- Keep the existing named database volume so the new container reuses the current data directory.
- Make sure `DB_HOST` still matches the database service name from your Docker Compose file. In the packaged YAFFA Docker setup, the service is named `db`.
- Verify that your Docker deployment does not use `DB_USERNAME=root`, because the official `mysql` image does not support initializing `MYSQL_USER=root`.
- Prefer restarting the database first, then the YAFFA application containers, to minimize user impact during the first startup on the new image.

## Upgrade from YAFFA 2.x to 3.x

This version introduces several significant changes:

- **Transaction Types Refactored** — The `transaction_types` database table has been replaced with a PHP enum, which requires a database migration.
- **AI Document Processing** — A fully new feature for uploading and AI-processing documents (PDFs, images, emails) into draft transactions. This is optional, but brings new environment variables and new database tables.
- **Email Processing Migrated** — The former dedicated email-receipts feature has been refactored into the AI document processing pipeline. The `received_mails` table schema is changed and legacy data is partly migrated.
- **Google Drive Integration** — A new optional feature for automatically importing documents from a Google Drive folder.
- **Category Learning** — A new feature for storing and reusing AI-suggested category mappings to enhance transaction categorization.

### Breaking Changes

- **Transaction Types Refactored**: The `transaction_types` database table has been removed and replaced with a PHP enum (`App\Enums\TransactionType`).
    - The `transactions` table now uses a `transaction_type` ENUM column instead of a foreign key to the `transaction_types` table.
    - This change cannot be automatically reversed by Laravel migrations, so a backup of your database is essential before proceeding with the migration.

- **Data Migration**: All existing transactions will be automatically migrated from `transaction_type_id` to the new `transaction_type` enum column.
    - IDs 1-8 and 11 map to the active transaction types.
    - IDs 9-10 (previously unused) drop support.
    - **WARNING**: If you have transactions with IDs 9 or 10, the migration will fail. You must either delete these transactions or reassign them to a valid type before running the migration.

- **Email Processing Refactored**: The `received_mails` table has been restructured. The columns `transaction_data`, `processed`, `handled`, and `transaction_id` are dropped.
    - All previously processed received mails (where `processed = true`) are automatically migrated to the new `ai_documents` table.
    - Unprocessed mails are intentionally not converted and will be discarded.
    - The dedicated email processing pages and routes have been removed; email-sourced receipts are now accessible under **AI Documents**.

- **Investment Price Providers Refactored**: The `investment_provider_configs` table has been introduced to store user-specific credentials and settings for investment price providers. Instead of global .env settings, users can now configure providers individually, and the scheduler checks for config availability before dispatching jobs.

- **API Changes**: Several API endpoints have been changed or removed with the intent of adopting versioning and a more consistent naming convention. If you have any custom integrations or scripts that interact with the YAFFA API, you will need to review and update them according to the new API structure.

- **Database Changes**: Some database columns were not marked as `signed` in YAFFA 2.x, even though they should be. In YAFFA 3.x, these columns are now `UNSIGNED`, which means that any negative values in these columns will cause the migration to fail. Why the app should have prevented capturing such values, this is still a risk during the migration. The pre-upgrade safety check command (see below) can help identify such issues before running the migration.

### Step-by-step Guide

#### 1. Upgrade to the latest YAFFA 2.x release

Before installing YAFFA 3.x, first update to the latest available YAFFA 2.x release. This ensures the pre-upgrade safety check command is available in your existing installation.

It is also needed to be on the latest 2.x release, as all migration files of the 2.x series are moved into a schema file, and the migration path might not be complete if you are on an older 2.x release.

#### 2. Run the pre-upgrade safety check command (optional but recommended)

Run the following command on the latest YAFFA 2.x release before installing YAFFA 3.x:

```bash
php artisan app:upgrade:check-3x
```

This command is read-only and checks for known data issues that would block the 3.x database migrations.
At the moment, it validates the following:

- presence of unsupported legacy `transaction_type_id` values (`9` or `10`)
- negative values in decimal columns that will become `UNSIGNED` in YAFFA 3.x

If the command reports any issues, fix them first, then run the command again until it succeeds.

#### 3. Backup your database

Before running any migrations, create a complete backup of your database.
This is crucial in case anything goes wrong during the migration process, allowing you to restore your data to its previous state.
Additionally, there's no native downgrade path for this migration, so a backup is your safety net if you need to revert for any reason to version 2.x.

```bash
# Example for MySQL/MariaDB
# On Linux/macOS:
mysqldump -u username -p database_name > yaffa_backup_$(date +%Y%m%d).sql

# On Windows (PowerShell):
mysqldump -u username -p database_name > "yaffa_backup_$(Get-Date -Format 'yyyyMMdd').sql"

# Example for Docker, backing up a named volume (Windows PowerShell):
docker run --rm -v yaffa_yaffa_db:/data -v ${PWD}:/backup alpine tar czf /backup/yaffa_db.tar.gz -C /data .

# Example for Docker, backing up YAFFA database from the MySQL container (Windows PowerShell):
docker exec yaffa-db-1 mysqldump -u<username> -p<password> yaffa_db 2>$null `  | Out-File -FilePath yaffa_sail-mysql.sql -Encoding UTF8

```

#### 4. Update your `.env` file

Add the following new environment variables to your `.env` file before running migrations, so that the configuration is picked up correctly during the migration and at runtime.

**AI Document Processing (required if using the feature):**

```env
# File upload limits for manual document submission
AI_DOCUMENT_MAX_FILES_PER_SUBMISSION=3
AI_DOCUMENT_MAX_FILE_SIZE_MB=20
AI_DOCUMENT_ALLOWED_TYPES=pdf,jpg,jpeg,png,txt
```

**Tesseract OCR (optional — only needed if you want to process images without a Vision AI model):**

```env
TESSERACT_ENABLED=false
TESSERACT_MODE=binary
TESSERACT_PATH=/usr/bin/tesseract
TESSERACT_HTTP_HOST=localhost
TESSERACT_HTTP_PORT=8888
TESSERACT_HTTP_TIMEOUT=30
```

| Variable                 | Default              | Description                                                        |
| ------------------------ | -------------------- | ------------------------------------------------------------------ |
| `TESSERACT_ENABLED`      | `false`              | Enable Tesseract OCR for image processing                          |
| `TESSERACT_MODE`         | `binary`             | Mode: `binary` (local executable) or `http` (sidecar)              |
| `TESSERACT_PATH`         | `/usr/bin/tesseract` | Path to the tesseract binary (binary mode only)                    |
| `TESSERACT_HTTP_HOST`    | `localhost`          | Tesseract sidecar hostname (http mode; use service name in Docker) |
| `TESSERACT_HTTP_PORT`    | `8888`               | Tesseract sidecar port (http mode only)                            |
| `TESSERACT_HTTP_TIMEOUT` | `30`                 | Request timeout in seconds (http mode only)                        |

**Source code users:** After editing your `.env`, clear the config cache before continuing:

```bash
php artisan config:clear
```

Docker users can skip this — the container entrypoint handles cache clearing automatically on restart.

**Alpha Vantage Investment Price Provider (optional — only needed if you use this provider):**

- Take a note of the value of `ALPHA_VANTAGE_KEY` in your `.env` file, and you can remove this obsolete global setting. (You'll need to re-enter it on the updated UI.)

#### 5. Install the new version of YAFFA and apply all changes

From this point, the steps differ depending on your hosting option. Follow only the section that applies to you.

##### Docker users

1. **Update your `docker-compose.yml`** to reflect the infrastructure changes:
    - Decide whether to use Tesseract OCR as a local service. It is disabled by default and not needed if you only use a Vision AI model for document processing, or if you don't use document processing at all.
    - If you want to use Tesseract OCR, uncomment the relevant lines in the `depends_on` section of the `app` service and uncomment the entire `tesseract` service definition.
    - If using Tesseract in `http` mode, set `TESSERACT_HTTP_HOST` to the Docker service name (e.g., `tesseract`) and set `TESSERACT_ENABLED=true`.
    - Make sure `DB_HOST` matches the database service name in the compose file. In the default packaged Docker setup, this is `db`.
    - If you are updating to a compose file that switches the database image from `mysql/mysql-server:8.0` to `mysql:8.0`, keep the existing named database volume in place. This allows the upgraded container to reuse the current data directory instead of initializing a fresh database.
    - Before the first start on the new MySQL image, verify that your Docker deployment does not use `DB_USERNAME=root`. The official `mysql` image does not support initializing `MYSQL_USER=root`. Use a dedicated application user instead, such as the default `yaffa_user` from `.env.example`.

2. **Pull the latest image and restart your container**:

    ```bash
    docker compose pull
    docker compose stop app scheduler
    docker compose up -d db
    docker compose up -d app scheduler
    ```

    This restart order minimizes user impact during the MySQL image swap by letting the database finish its first startup on the new image before YAFFA reconnects.

    If you use different service names, adapt the commands accordingly. Avoid removing the database volume unless you intentionally want a fresh empty database.

    The container entrypoint automatically runs migrations, clears caches, and rebuilds assets on startup. No further action is required.

##### Source code users

1. **Pull the latest changes** from GitHub:

    ```bash
    git pull
    ```

2. **Install updated dependencies**:

    ```bash
    composer install
    ```

3. **Run the migrations**:

    ```bash
    php artisan migrate
    ```

    This will perform the following changes:
    - Add a new `transaction_type` ENUM column to the `transactions` table, migrate all data, and drop the legacy `transaction_type_id` column and `transaction_types` table.
    - Create new tables: `ai_documents`, `ai_document_files`, `ai_provider_configs`, `category_learning`, `google_drive_configs`, `ai_user_settings`.
    - Add an `ai_document_id` column to the `transactions` table.
    - Migrate processed `received_mails` rows into the `ai_documents` table, then drop the legacy `transaction_data`, `processed`, `handled`, and `transaction_id` columns from `received_mails`.

    **Note**: The transaction type migration is irreversible after the `transaction_types` table is dropped. Ensure you have a backup before proceeding.

4. **Clear caches**:

    ```bash
    php artisan config:clear
    php artisan cache:clear
    php artisan view:clear
    ```

5. **Rebuild frontend assets**:
    ```bash
    npm install && npm run build
    ```

#### 6. Configure Alpha Vantage price provider in the UI (if applicable)

If you have investments with automatic price retrieval using the Alpha Vantage provider, you need to re-enter your API key in the new provider configuration UI, and make sure to test the connection. Make this as soon as possible after the upgrade, because the scheduler will stop working for these investments until the provider config is not configured.

## Upgrade from YAFFA 1.x to 2.x

The main reason for increasing the version is the migration of the framework from Laravel 10 to Laravel 12.

### Breaking Changes

- Some of the environment variable names used by YAFFA were changed, and you need to update them as part of your migration.

### Step-by-step Guide

#### 1. Update your `.env` file with the following changes

- The broadcast driver key has been renamed. As YAFFA is not using this Laravel feature, the actual impact is minimal.

```diff
- BROADCAST_DRIVER=#your_value#
+ BROADCAST_CONNECTION=#your_value#
```

- The key for the cache driver has been renamed. Some YAFFA features rely on caching so you need to make this change.

```diff
- CACHE_DRIVER=#your_value#
+ CACHE_STORE=#your_value#
```

- The mail encryption environment variable has beeen renamed to be more generic, as not all mail schemes are encryption.
- Make sure to double-check the list of accepted values, and update if necessary. E.g. earlier `ssl` value should be changed to `smtp` or `smtps`, based on your server configuration.

```diff
- MAIL_ENCRYPTION=#your_value#
+ MAIL_SCHEME=#your_value#
```

- Add the following keys and default values that were introduced by Laravel 11. Customize them, if needed.

```diff
-
+ LOG_STACK=single
+ SESSION_ENCRYPT=false
+ SESSION_PATH=/
+ APP_MAINTENANCE_DRIVER=file
+ APP_MAINTENANCE_STORE=database
+ BCRYPT_ROUNDS=12
```

- Even though the language of the UI is controlled by user preferences, Laravel 11 introduced some environment variables related to locale, which should be added as default values for the application

```diff
-
+ APP_LOCALE=en
+ APP_FALLBACK_LOCALE=en
+ APP_FAKER_LOCALE=en_US
```

- Laravel Telescope is now installed in production, but disabled by default. Verify that the `TELESCOPE_ENABLED` flag is in a state as you need it.

#### 2. Run the actual update steps per your hosting option

- Update the code base from Packagist or GitHub. Make sure to install updated dependencies, run migrations, and clear cached assets.
- Pull the latest YAFFA image from Docker Hub, and restart your container. The entrypoint will take care of running the migrations and clearing various caches.
