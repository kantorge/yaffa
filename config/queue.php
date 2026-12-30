<?php

// Only the values that differ from the framework's config/queue.php: Laravel merges the connections by name,
// so each connection listed here must be complete.
return [

    'connections' => [

        // retry_after must stay above the longest job #[Timeout] (300 seconds): a job still running when it
        // expires is handed to another worker, and runs twice. Pinned by tests/Unit/Jobs/JobTimeoutTest.php.
        'database' => [
            'driver' => 'database',
            'connection' => env('DB_QUEUE_CONNECTION'),
            'table' => env('DB_QUEUE_TABLE', 'jobs'),
            'queue' => env('DB_QUEUE', 'default'),
            'retry_after' => (int) env('DB_QUEUE_RETRY_AFTER', 330),
            'after_commit' => false,
        ],

        'redis' => [
            'driver' => 'redis',
            'connection' => env('REDIS_QUEUE_CONNECTION', 'default'),
            'queue' => env('REDIS_QUEUE', 'default'),
            'retry_after' => (int) env('REDIS_QUEUE_RETRY_AFTER', 330),
            'block_for' => null,
            'after_commit' => false,
        ],

    ],

];
