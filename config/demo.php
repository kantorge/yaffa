<?php

return [
    'ai_provider' => env('DEMO_AI_PROVIDER'),
    'ai_model' => env('DEMO_AI_MODEL'),
    'ai_api_key' => env('DEMO_AI_API_KEY'),
    'investment_provider_key' => env('DEMO_INVESTMENT_PROVIDER_KEY'),
    'investment_provider_api_key' => env('DEMO_INVESTMENT_PROVIDER_API_KEY'),
    'investment_provider_credentials' => env('DEMO_INVESTMENT_PROVIDER_CREDENTIALS'),
    'investment_provider_enabled' => env('DEMO_INVESTMENT_PROVIDER_ENABLED', true),
    'google_drive_folder_id' => env('DEMO_GOOGLE_DRIVE_FOLDER_ID'),
    'google_drive_json_key_file' => env('DEMO_GOOGLE_DRIVE_JSON_KEY_FILE'),

    // The latest date present in database/seeders/demo.sql. A reset moves this day to today
    // (SandboxDemoDataExporter::shiftAnchorTo()) and stores today in storage/app, so that
    // dumping/promoting can move the dates back to this anchor exactly before export.
    'seed_anchor_date' => '2008-12-31',

    // Tables/columns in demo.sql whose dates are relative to seed_anchor_date and must be
    // shifted in lockstep by both app:sandbox:reset-database and the sandbox dump/promote commands.
    // Shifts are by whole days, so the seed ends today; 'unit' => 'month' shifts by calendar months
    // instead (budgets, whose periods start on the 1st). An optional rrule_column names a RFC 5545
    // RRULE column whose UNTIL date is shifted too (it is stored inside the string, so it can't be
    // listed under columns), snap_column a date moved afterwards onto the nearest occurrence of that rule
    // (a day shift can move a monthly next date off its day of month). scope/scope_raw limit the rows: user 2 (the test user) and investment
    // prices added after the load (fetched ones have created_at) are not seed data of user 1.
    'seed_date_shift_columns' => [
        'transactions' => ['columns' => ['date'], 'scope' => ['user_id' => 1]],
        'transaction_schedules' => ['columns' => ['start_date', 'next_date'], 'scope' => null, 'rrule_column' => 'rrule', 'snap_column' => 'next_date'],
        'budgets' => ['columns' => ['start_date'], 'scope' => ['user_id' => 1], 'rrule_column' => 'rrule', 'unit' => 'month'],
        'transaction_templates' => ['columns' => ['last_used_at'], 'scope' => ['user_id' => 1]],
        'investment_prices' => [
            'columns' => ['date'],
            'scope' => null,
            'scope_raw' => 'created_at IS NULL AND investment_id IN (SELECT id FROM investments WHERE user_id = 1)',
        ],
    ],

    // Columns the reset itself fills in, left out of dumps so a promote can't freeze them into
    // demo.sql (e.g. "Missing required provider credentials" of a sandbox without a provider key,
    // or the links of the auto-recorded demo transactions to the AI documents the reset creates).
    'runtime_columns' => [
        'investments' => ['last_price_fetch_attempted_at', 'last_price_fetch_succeeded_at', 'last_price_fetch_error_at', 'last_price_fetch_error_message'],
        'transactions' => ['ai_document_id'],
    ],

    // Tables where reset-database's own post-load steps (not the demo.sql load itself) create
    // rows through Eloquent - e.g. the investment price-fetch job, or the sample received-mail
    // simulation. Eloquent always sets created_at; raw-loaded seed rows never do. So exporting
    // only rows with created_at IS NULL keeps hand-curated/seed rows while dropping anything
    // regenerated live, without needing a dedicated "is this a seed row" flag.
    'seed_only_tables' => [
        'investment_prices',
        'received_mails',
    ],
];
