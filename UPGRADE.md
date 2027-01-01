# Upgrade guide

Breaking changes of major versions, and changes within a major version that may need operator action.

- [Upgrade within YAFFA 4.x](#upgrade-within-yaffa-4x)
- [Upgrade from YAFFA 3.x to 4.x](#upgrade-from-yaffa-3x-to-4x)
- [Upgrade within YAFFA 3.x](#upgrade-within-yaffa-3x)
- [Upgrade from YAFFA 2.x to 3.x](#upgrade-from-yaffa-2x-to-3x)
- [Upgrade from YAFFA 1.x to 2.x](#upgrade-from-yaffa-1x-to-2x)

## Upgrade within YAFFA 4.x

Follow the usual update procedure for your hosting option, including `php artisan migrate` (the Docker image runs it on start). Also check the notes below.

### AI: several providers, and a provider per task

Users can now add any number of AI providers and choose which one does which task: reading images, extracting data, matching records, matching categories and suggesting import profiles. Run `php artisan migrate`. Each user's existing provider becomes their default provider, which does every task that has no provider of its own, so no action is needed.

What changes for users:

- **Matching no longer sees the full document.** The requests that match accounts, payees, investments and categories used to repeat all earlier prompts, including the text of the document. Now they only get what they need, such as the name to match, the transaction type and the user's note. The "prompt history" setting that controlled this is removed, and users' choices for it are deleted.
- **AI hints are now used for matching too**, not only for extracting data. As matching does not see the document, a condition about its text belongs in the trigger text of the hint, not in the hint itself.
- If a user chooses Tesseract or a provider for reading images, only that one is used. If it fails, the document fails too. If a provider finds no text in an image, that alone is not a failure: the image is skipped, and the document fails if none of its files has any text. Without a choice, Tesseract is still tried first, then the default provider if it can read images (its model supports it, and Vision AI is enabled for it). Otherwise the document fails.
- The API key is optional for OpenAI-compatible servers.

What changes for API clients (all of these routes need the `settings` ability):

- New routes: `GET|POST /api/v1/ai/providers`, `PATCH|DELETE /api/v1/ai/providers/{id}`, `POST /api/v1/ai/providers/test` and `GET|PATCH /api/v1/ai/tasks`.
- The `/api/v1/ai/config` routes still work but are deprecated. `GET` returns the default provider, and `POST` still refuses a second provider.
- **A stored API key is only used with the provider and base URL it was saved for.** This also applies to the deprecated routes. Changing either one requires sending a new `api_key`; for OpenAI-compatible servers, where the key is optional, the old key is removed instead.
- Updating a provider returns `409` if another request changed its provider, model, URL or key at the same time. Load it again and retry.
- `prompt_chat_history_enabled` is no longer returned by `/api/v1/ai/settings`, and is ignored if sent.
- In sandbox mode, the routes that change or test AI providers, or change AI tasks, return `403`.

### Background jobs: long jobs no longer run twice

A job that ran for more than 90 seconds could be started again while still running. The limit is now 330 seconds. If you set `REDIS_QUEUE_RETRY_AFTER` or `DB_QUEUE_RETRY_AFTER` in your `.env`, remove it or use a value above 300.

- **Docker users:** add these lines to the `scheduler` service in your own copy of `docker-compose.yml`, otherwise stopping the container still interrupts running jobs. Stopping it can then take up to 5.5 minutes while a long job is running.

    ```yaml
    stop_signal: SIGTERM
    stop_grace_period: 330s
    ```

- **Source code users:** run `php artisan config:cache` if you cache the configuration, then `php artisan queue:restart`.

### Investment prices: clear old update locks

If a worker was killed while updating an investment's price, that investment stayed locked and its price was never updated again. New locks expire after 330 seconds, but older ones never do. Clear them once, after stopping the old workers and before starting the new ones. The command works with any cache store, uses your configured prefixes and database, and removes only the investment price locks of this installation. It prints the number of removed locks; 0 is fine.

Don't use `php artisan cache:clear --locks` for this: with the default Redis setup it also deletes all queued jobs.

- **Docker users**, in the directory of your `docker-compose.yml`:

    ```bash
    docker compose pull
    docker compose stop app scheduler
    docker compose run --rm --no-deps --entrypoint php app artisan tinker --execute='$n = 0; foreach (App\Models\Investment::all() as $i) { $job = new App\Jobs\GetInvestmentPrices($i); $lock = Cache::lock($job->middleware()[0]->getLockKey($job)); $n += $lock->get() ? 0 : 1; $lock->forceRelease(); } echo $n;'
    docker compose up -d
    ```

- **Source code users:** stop your queue workers, update the code and its dependencies, run the command below, then start the workers.

    ```bash
    php artisan tinker --execute='$n = 0; foreach (App\Models\Investment::all() as $i) { $job = new App\Jobs\GetInvestmentPrices($i); $lock = Cache::lock($job->middleware()[0]->getLockKey($job)); $n += $lock->get() ? 0 : 1; $lock->forceRelease(); } echo $n;'
    ```

### Account monthly summaries: rebuilt after migrating

Summary rows are now stored per flow (income, expense, transfer, investment). `php artisan migrate` queues a rebuild for every user, which needs a running queue worker (the Docker image starts one). If the queue was not reachable during the migration, the nightly run at 05:00 (needs the scheduler) does it, or run `php artisan app:cache:account-monthly-summaries`.

During the rebuild, for up to an hour, the cash plan and the cash flow report with forecast return `result: busy`. If old rows remain and no rebuild is running, the reports use the old rows, and the cash plan can show a scheduled transfer as income or expense (with a note about it).

The rebuild also changes the current month's forecast: a budget now counts only what is left of it this month, so spending already recorded is no longer counted twice. Other months are unchanged.

### API: `GET /api/v1/transactions` returns at most 5,000 transactions by default

If more transactions match the filters, the API returns none of them, but a 422 response with `error.code` = `TOO_MANY_TRANSACTIONS`, `error.count` and `error.limit`. API clients should narrow the filters, or add `unlimited=1` to get all matches. `only_count=1` is not limited. In the app, the affected pages ask whether to load all transactions.

### Development setup: the Sail compose file is renamed

This affects only the Laravel Sail development setup. The `docker-compose.yml` in the repository root is now `docker-compose.dev.yml`, so that it is not mistaken for the production file, `docker/docker-compose.yml`.

- Add `SAIL_FILES=docker-compose.dev.yml` to your `.env`, otherwise Sail does not find the file.
- If you have a `docker-compose.override.yml`, it is no longer loaded automatically. List it too: `SAIL_FILES=docker-compose.dev.yml:docker-compose.override.yml`.
- If you run `docker compose` in the repository root without Sail, set `COMPOSE_FILE` to the same value. On native Windows (not WSL), separate the files with `;` instead of `:`, or set `COMPOSE_PATH_SEPARATOR=:`.

### Development setup: Mailpit replaces MailHog

This affects only the Laravel Sail development setup. An optional MailHog service in your own copy of `docker/docker-compose.yml` keeps working.

- In your `.env`, change `MAIL_HOST=mailhog` to `MAIL_HOST=mailpit`. `MAIL_URL` overrides it, so if you set that, change the host there too (for example `smtp://mailpit:1025`). Rename `FORWARD_MAILHOG_PORT` and `FORWARD_MAILHOG_DASHBOARD_PORT` to `FORWARD_MAILPIT_PORT` and `FORWARD_MAILPIT_DASHBOARD_PORT`. The default ports are the same.
- Run `vendor/bin/sail up -d --remove-orphans` to remove the old container and free its ports.
- Restart any running queue worker, then check with `vendor/bin/sail artisan app:mail:preview` that sample mails appear in the Mailpit dashboard (needs `APP_ENV=local` and `MAIL_MAILER=smtp`).

### Telescope: logs are recorded, fewer watchers run outside local development

If Telescope is enabled, it now records log messages of level `error` and above (change it with `TELESCOPE_LOG_LEVEL`). Outside of the `local` environment, the batch, cache, client request, command, dump, gate, mail, model, notification, redis and view watchers are off by default, even for monitored tags. Set the matching `TELESCOPE_*_WATCHER=true` variable to turn one back on. Entries older than 7 days are now pruned even if Telescope is disabled, as long as the scheduler is running (with `RUNS_SCHEDULER=TRUE`).

### API keys could be stored in logs and Telescope

New entries no longer contain these keys, but existing ones are not changed.

**Gemini and Anthropic keys** could be stored in plain text by Telescope's client request watcher. It is on by default with `APP_ENV=local`; elsewhere only if you set `TELESCOPE_CLIENT_REQUEST_WATCHER=true`, and only for monitored tags. If you used it, run `php artisan telescope:clear` (this deletes all Telescope entries) and consider replacing the keys.

**Alpha Vantage keys**, and Custom API provider keys that are part of the endpoint URL or query, were included in the error messages of failed price requests. If such requests failed in the past, consider replacing the keys and removing the old messages:

- Delete old files in `storage/logs`, and run `php artisan telescope:clear` and `php artisan queue:flush` (this deletes all failed jobs).
- Clear the messages stored in the database. Saving the provider settings or replacing the key does not remove them.

    ```sql
    UPDATE investments SET last_price_fetch_error_message = NULL WHERE last_price_fetch_error_message IS NOT NULL;
    UPDATE investment_provider_configs SET last_error = NULL WHERE last_error IS NOT NULL;
    ```

### Stricter validation of existing data

These rules apply to new changes. Existing data is not modified, but except for payees, an affected record must be corrected the next time it is edited.

**Transaction items can't exceed the transaction amount.** Saving such a withdrawal or deposit is refused, also through the API (`422`, error key `items`).

**Categories can have only one level of nesting.** A category that has both a parent and subcategories can't be saved, and neither can its subcategories. To fix it, choose "No parent category" for it, or give its subcategories a top-level parent or none. To find such categories:

```sql
SELECT c.id, c.name FROM categories c
WHERE c.parent_id IS NOT NULL
  AND EXISTS (SELECT 1 FROM categories child WHERE child.parent_id = c.id);
```

**Currency ISO codes must be exactly three letters** (A–Z). Amounts in a currency with any other code are shown as a number followed by the code.

**Payee names and aliases must be unique per user once normalized.** Accents, punctuation, numbers and company suffixes such as `Kft`, `Ltd`, `GmbH` are ignored, so `OMV 4471` and `omv` collide. A collision returns a `422` on `name` or `alias`. Only changed values are checked, so existing duplicates can stay.

### Payee profiles

Run `php artisan app:payees:recalculate-profiles` once after upgrading to build the history profile of existing payees, or wait for the nightly run at 02:30 (needs the scheduler).

### AI: OpenAI-compatible providers

Users can now set a custom base URL, API key and model name (OpenRouter, LiteLLM, vLLM, Ollama, LM Studio, ...). Vision AI only works if the chosen model accepts images.

Custom endpoints must resolve to a public host. To allow private/LAN hosts (for example a local Ollama) for the whole instance, set `AI_ALLOW_PRIVATE_ENDPOINTS=true`; link-local and cloud-metadata addresses stay blocked. In Docker, `localhost` is the container itself: use the host's LAN IP or `host.docker.internal`.

### Emails

- **Source code users: run `php artisan view:clear` after upgrading.** Without it, Laravel can keep sending the old plain-text version of an email next to the new HTML one.
- Notification emails, including password reset and Google Drive import, now use the language set in the user's profile instead of the app's default.

### Docker users: database image moves from MySQL 8.0 to 8.4

MySQL 8.0 reached end of life in April 2026, so the packaged `docker-compose.yml` now uses `mysql:8.4` (LTS). **Your stack stays on 8.0 until you update your own copy of `docker-compose.yml`.** The application works on both; 8.4 is the tested and recommended version, also for installations without Docker.

- **The first start on 8.4 upgrades your data directory in place, and this cannot be rolled back.** Back up the `yaffa_db` volume (for example with `mysqldump`) first.
- Keep the existing named database volume so the new container reuses your data.
- MySQL 8.4 disables the `mysql_native_password` plugin by default. If you created custom database accounts that use it, switch them to `caching_sha2_password`.

### Docker users: smaller application image

`mysqldump`, `git` and `composer` are no longer included in the `app` container. To back up the database, run `mysqldump` in the `db` container.

### AI documents: statuses, retention and waiting documents

- **Reprocessing is restricted** to documents in `ready_for_review`, `processing_failed` and `dismissed`.
- **Retention covers every closed status.** If a user has set a retention period, `finalized`, `auto_recorded`, `duplicate` and `dismissed` documents are all deleted after it (previously only finalized ones).
- **AI off holds documents instead of refusing them.** They wait as `ready_for_processing`, and are processed when the user turns AI processing on. Dismiss or delete the ones you don't want processed; retention does not delete them while they wait.

### API changes

Relevant only if you have a custom API integration.

- `GET /api/v1/documents` has new `status` values: `auto_recorded`, `duplicate`, `awaiting_itemization` and `dismissed`.
- The `custom_prompt` field of AI documents is renamed to `note` (also in the database) and limited to 500 characters.
- `GET /api/v1/documents` returns fewer fields. Fetch `GET /api/v1/documents/{id}`, which is unchanged, if you need the rest:
    - Removed from each document: `ai_chat_history` and `google_drive_file_id`.
    - Reduced: `received_mail` (`id`, `subject`), `ai_document_files[]` (`id`, `ai_document_id`, `file_name`), `transaction` (`id`, `ai_document_id`), `origins[]` (no `decision_reason`).
    - Removed from `processed_transaction_data` items: `recommended_category_full_name`, `category_full_name` and `tags`.
- If `APP_TIMEZONE` is not `UTC`, dates in JSON now keep the app timezone and its offset (`2024-01-01T00:00:00.000000+01:00`) instead of being converted to UTC (`2023-12-31T23:00:00.000000Z`). The moment in time is the same.

### Mobile app support

- The Docker image now sets PHP `upload_max_filesize=20M` and `post_max_size=100M`. Without the image, raise these yourself, together with any change to `AI_DOCUMENT_MAX_FILE_SIZE_MB`. Reverse proxies need their own limit too (nginx: `client_max_body_size`).
- Phone uploads need `AI_DOCUMENT_ALLOWED_TYPES=jpg,jpeg,png,pdf` (the default is `txt`).

### Sentry support removed

Exceptions are no longer reported to Sentry, only written to the configured Laravel log channel. You can delete `SENTRY_LARAVEL_DSN` and `SENTRY_TRACES_SAMPLE_RATE` from your `.env`.

## Upgrade from YAFFA 3.x to 4.x

This version replaces the `budget` flag of transactions with a standalone `Budget` entity: a category-level spending or income target with no linked transaction. See [`.ai/docs/assets/budget/budget.md`](.ai/docs/assets/budget/budget.md) and [`.ai/docs/assets/transactions/schedules.md`](.ai/docs/assets/transactions/schedules.md) for the concepts.

### Breaking Changes

- **`transactions.budget` column removed**, with the "Budget" checkbox on the transaction form. A scheduled withdrawal or deposit with categorized items now always counts toward the budget comparison; there is no opt-out.
- **Budget-only transactions are converted.** Transactions with `schedule = false, budget = true` become one `Budget` row per distinct category, then are **hard-deleted** from `transactions`. Budgets are managed on the Planning → Schedules and budgets page.
- **Recurrence is stored in a single `rrule` column** (RFC 5545), replacing `transaction_schedules.frequency`/`interval`/`count`/`end_date` (and, if present, `by_day`/`by_month`). The fields in the UI and API are unchanged.
- **`transaction_details_standard.account_from_id`/`account_to_id` are now `NOT NULL`.**
- **API changes:**
    - `GET /api/v1/transactions/scheduled-items`: the `type` parameter no longer accepts `budget`, `budget_only`, `both`, or `any`, only `schedule` and `none`. A new `includeBudgets=1` parameter adds `Budget` rows to the response.
    - The budget chart report endpoint's periods now also include `budgetBreakdown` (the contributing `Budget` rows, with `account_id`/`account_name`) and `scheduleBreakdown` arrays.
    - New endpoints: `GET/POST /api/v1/budgets`, `GET/PATCH/DELETE /api/v1/budgets/{budget}`.
    - Money and quantity fields are now decimal strings, see [below](#api-response-precision-decimal-string-wire-format).
- **reCAPTCHA support removed.** You can delete `RECAPTCHA_SITE_KEY`/`RECAPTCHA_SECRET_KEY` from your `.env`. If you expose a public instance, note that this bot protection is gone (login attempts remain rate limited, and users can enable two-factor authentication).

### API Response Precision (Decimal String Wire Format)

Money and quantities now use exact decimal arithmetic instead of floats.

**PHP extension:** `ext-bcmath` is now required. If you run PHP outside Sail/Docker, check it before upgrading (`php -m | grep bcmath`).

**Custom API integrations:** these `/api/v1/*` fields are now **decimal strings instead of JSON numbers**. Report endpoints (`/api/v1/reports/*`) still return numbers.

- `transaction_items[].amount`
- `config.amount_from` / `config.amount_to`, and their computed `amount_from_base` / `amount_to_base` / `amount_in_base` counterparts (standard transactions)
- `config.price` / `config.commission` / `config.tax` / `config.dividend` / `config.quantity` (investment transactions)
- `investment_prices[].price`
- `accounts[].config.opening_balance`
- `accounts[].config.cash_band_min` / `accounts[].config.cash_band_max` (the cash plan's band; `null` when none is stored)
- `currency_rates[].rate`

**Investment transactions with mismatched currencies:** if the currency of an account or investment was changed after a transaction was recorded, the two may no longer match. The cash-flow value of such a transaction is now `null`. After upgrading, search your logs for "Investment transaction cash flow spans mismatched currencies (legacy data)", which includes the transaction ID, and correct the transaction or the account/investment currency.

### Automatic Cleanup of Old AI Documents

Users can set "Delete closed documents after (days)" in their AI settings. A daily task then deletes their older **closed** (finalized, automatically recorded, duplicate or dismissed) AI documents, with the stored files and received emails. The transactions created from them are kept. By default it is blank and nothing is deleted.

- Deleted documents cannot be restored. Back up before enabling it on an existing installation.
- Documents in any other status are never deleted; users get a daily reminder email about the old ones.
- It needs `RUNS_SCHEDULER`, a queue worker and, for the reminders, a mail configuration.
- **Google Drive imports:** without a post-import action, imported files stay in the monitored folder, and a manual full sync can import them again after their documents are deleted. Configure a post-import action (move or rename processed files) first.
- The "Old AI document cleanup" action of the maintenance page follows the same rules, so it deletes documents, not only files.
- Deleting an AI document no longer deletes the transaction created from it.
- `AI_DOCUMENT_FILE_RETENTION_DAYS` from earlier example files never had an effect; you can delete it.

### API Access Tokens & Two-Factor Authentication

Both are optional and managed from `/user/settings`.

- Personal access tokens are limited to their scopes (`read`, `write`, `settings`); other actions return a `403`. If you created a token earlier with `$user->createToken(...)` in the console, revoke it and create a new one.
- New optional environment variables: `API_TOKEN_MAX_LIFETIME_DAYS` (default `365`) and `SCRAMBLE_PROD_AUTH` (who can view the API docs at `/docs/api` outside the `local` environment; default `none`, i.e. hidden).

### Changed totals in Find Transactions

"Matching items only" now also applies to the Summary and Timeline tabs. For split transactions, these totals can be lower than before, because only the matching items are counted.

### Step-by-step Guide

#### 1. Upgrade to the latest YAFFA 3.x release

You need 3.6.0 or later for the check in the next step.

#### 2. Run the pre-upgrade safety check command (optional but recommended)

Run this read-only command while still on 3.x (4.x no longer has it):

```bash
php artisan app:check:budget-migration
```

It reports data that cannot be converted safely:

- a budget-only transaction with zero transaction items
- a budget-only transaction where the only non-null account side is actually a payee, not a real account
- a transfer or investment transaction with a stray `budget = true` flag
- a budget-only transaction whose currency doesn't match its linked account's current currency

The 4.x migration **refuses to run** while any of these exist. Edit or delete the reported transactions, then run the command again until it succeeds.

#### 3. Backup your database

**A backup is your only way back to 3.x.** `php artisan migrate:rollback` restores the table structure but not the data: every schedule loses its recurrence settings, and the converted budget-only transactions are not re-created. To go back, restore the backup and reinstall the 3.x release.

```bash
# Example for MySQL/MariaDB
mysqldump -u username -p database_name > yaffa_backup_$(date +%Y%m%d).sql
```

See the [2.x to 3.x guide](#upgrade-from-yaffa-2x-to-3x) for Docker examples.

#### 4. Install the new version and apply all changes

Laravel 13 changed the default `CACHE_PREFIX`, `REDIS_PREFIX` and `SESSION_COOKIE` values. If your `.env` doesn't set them, add the previous values to keep your existing cache, session and queue data (replace `yaffa` with the slug of your own `APP_NAME` if you've customized it):

```env
CACHE_PREFIX=yaffa_cache_
REDIS_PREFIX=yaffa_database_
SESSION_COOKIE=yaffa_session
```

##### Docker users

```bash
docker compose pull
docker compose stop app scheduler
docker compose up -d db
docker compose up -d app scheduler
```

The `app` container runs the migrations, clears caches, and rebuilds assets on startup. The `scheduler` container waits for it to become healthy.

- **`APP_KEY` can be left empty.** The container then generates one on first boot and keeps it in the storage volume (`storage/app/.app_key`). An `APP_KEY` you already set keeps being used. Do not delete the storage volume without keeping a copy of the key, since it protects sessions and encrypted data.
- **The Caddy reverse proxy is now a Compose profile.** If you uncommented the old Caddy block by hand, re-apply your Caddyfile/domain setup on the new `docker-compose.yml` and start it with `docker compose --profile https up -d`. Also set `APP_PORT` in your `.env` (e.g. `APP_PORT=127.0.0.1:8080`), so the `app` service doesn't try to bind host port 80 alongside Caddy.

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

Besides the changes above, the migration adds unique keys, and first removes duplicate rows from `transaction_items_tags` (the oldest is kept) and `account_entity_category_preference` (the most recently saved is kept).

#### 5. Review your converted Budgets (recommended)

Open **Planning → Schedules and budgets** and filter to "Budget" rows. A converted `Budget` belongs to an account only if its original transaction had a real account attached.

## Upgrade within YAFFA 3.x

If the updated `docker-compose.yml` changes your database image from `mysql/mysql-server:8.0` to `mysql:8.0`, follow the Docker notes in [step 5 of the 3.x upgrade](#5-install-the-new-version-of-yaffa-and-apply-all-changes) before restarting the stack. Most other 3.x upgrades need no manual steps.

## Upgrade from YAFFA 2.x to 3.x

### Breaking Changes

- **Transaction types**: the `transaction_types` table is replaced with a PHP enum (`App\Enums\TransactionType`), and `transactions.transaction_type_id` with a `transaction_type` ENUM column. Existing transactions are migrated automatically, but **the migration fails if you have transactions with type ID 9 or 10** (previously unused). Delete them or assign a valid type first.
- **Unsigned columns**: some decimal columns are now `UNSIGNED`, so negative values in them make the migration fail. The check in step 2 finds them.
- **Email processing**: received emails are now handled as AI documents, and the old email pages are removed. Processed mails are migrated to `ai_documents`; **unprocessed mails are discarded**. The columns `transaction_data`, `processed`, `handled`, and `transaction_id` of `received_mails` are dropped.
- **Investment price providers**: credentials are now set per user in the UI instead of globally in `.env`.
- **API**: several endpoints were renamed, versioned or removed. Review any custom integrations.

New optional features are AI document processing, Google Drive import and category learning.

### Step-by-step Guide

#### 1. Upgrade to the latest YAFFA 2.x release

This is required: the 2.x migrations are merged into a schema file, so upgrading from an older 2.x release may be incomplete. It also provides the check in the next step.

#### 2. Run the pre-upgrade safety check command (optional but recommended)

Run this read-only command while still on 2.x:

```bash
php artisan app:upgrade:check-3x
```

It reports the transaction type IDs and negative values described above. Fix any issues, then run it again until it succeeds.

#### 3. Backup your database

The migration cannot be reversed, so a backup is your only way back to 2.x.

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

**AI Document Processing (required if using the feature):**

```env
# File upload limits for manual document submission
AI_DOCUMENT_MAX_FILES_PER_SUBMISSION=3
AI_DOCUMENT_MAX_FILE_SIZE_MB=20
AI_DOCUMENT_ALLOWED_TYPES=pdf,jpg,jpeg,png,txt
```

**Tesseract OCR (optional, only needed to process images without a Vision AI model):**

```env
TESSERACT_ENABLED=false
# binary (local executable) or http (sidecar)
TESSERACT_MODE=binary
# binary mode only
TESSERACT_PATH=/usr/bin/tesseract
# http mode only; in Docker, the host is the service name (e.g. tesseract)
TESSERACT_HTTP_HOST=localhost
TESSERACT_HTTP_PORT=8888
TESSERACT_HTTP_TIMEOUT=30
```

**Alpha Vantage (only if you use this provider):** take a note of your `ALPHA_VANTAGE_KEY`, then remove it from `.env`. You'll need to enter it in the UI in step 6.

#### 5. Install the new version of YAFFA and apply all changes

##### Docker users

1. Update your `docker-compose.yml`:
    - If the database image changes from `mysql/mysql-server:8.0` to `mysql:8.0`, keep the existing named database volume, so that the new container reuses your data.
    - Make sure `DB_USERNAME` is not `root`: the official `mysql` image does not support it. Use a dedicated user, such as the default `yaffa_user` from `.env.example`.
    - Make sure `DB_HOST` matches the name of the database service (`db` in the packaged setup).
    - To use Tesseract OCR, uncomment the `tesseract` service and the related lines in the `depends_on` section of the `app` service, and set `TESSERACT_ENABLED=true`.

2. Pull the latest image and restart. Starting the database first lets it finish its first startup on the new image before YAFFA reconnects.

    ```bash
    docker compose pull
    docker compose stop app scheduler
    docker compose up -d db
    docker compose up -d app scheduler
    ```

    The container runs the migrations, clears caches, and rebuilds assets on startup.

##### Source code users

```bash
git pull
composer install
php artisan config:clear
php artisan migrate
php artisan cache:clear
php artisan view:clear
npm install && npm run build
```

#### 6. Configure Alpha Vantage price provider in the UI (if applicable)

Enter your API key in the new provider configuration UI and test the connection. Do this soon after the upgrade: prices of the affected investments are not updated until then.

## Upgrade from YAFFA 1.x to 2.x

The framework is upgraded from Laravel 10 to Laravel 12, which renames some environment variables.

### Step-by-step Guide

#### 1. Update your `.env` file with the following changes

- Rename these keys. Check the value of `MAIL_SCHEME` too: for example, `ssl` should be changed to `smtp` or `smtps`, based on your server configuration.

```diff
- BROADCAST_DRIVER=#your_value#
+ BROADCAST_CONNECTION=#your_value#
- CACHE_DRIVER=#your_value#
+ CACHE_STORE=#your_value#
- MAIL_ENCRYPTION=#your_value#
+ MAIL_SCHEME=#your_value#
```

- Add these new keys, and customize the values if needed. The language of the UI is still controlled by user preferences; the locale keys are only defaults.

```diff
+ LOG_STACK=single
+ SESSION_ENCRYPT=false
+ SESSION_PATH=/
+ APP_MAINTENANCE_DRIVER=file
+ APP_MAINTENANCE_STORE=database
+ BCRYPT_ROUNDS=12
+ APP_LOCALE=en
+ APP_FALLBACK_LOCALE=en
+ APP_FAKER_LOCALE=en_US
```

- Laravel Telescope is now installed in production, but disabled by default. Verify that `TELESCOPE_ENABLED` is set as you need it.

#### 2. Run the actual update steps per your hosting option

- **Source code users:** update the code from Packagist or GitHub, install the updated dependencies, run the migrations, and clear the caches.
- **Docker users:** pull the latest YAFFA image from Docker Hub and restart your container. It runs the migrations and clears the caches.
