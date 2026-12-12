<?php

return [
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/'),

    'receipts' => [
        'disk' => env('RECEIPTS_DISK', 'local'),
        's3_bucket_owner_enforced' => (bool) env('RECEIPTS_S3_BUCKET_OWNER_ENFORCED', false),
    ],

    'ai' => [
        // Keep these in step: client timeout < PHP time limit < cache lock < queue retry_after.
        // See docs/ARCHITECTURE.md ("Time-outs").
        'connect_timeout' => (int) env('OPENAI_CONNECT_TIMEOUT', 10),
        'timeout' => (int) env('OPENAI_TIMEOUT', 100),
        'request_time_limit' => (int) env('AI_REQUEST_TIME_LIMIT', 120),
        'lock_seconds' => (int) env('AI_LOCK_SECONDS', 180),
        // After insufficient_quota no further OpenAI calls are made for this many minutes.
        'quota_pause_minutes' => (int) env('AI_QUOTA_PAUSE_MINUTES', 15),
    ],
];
