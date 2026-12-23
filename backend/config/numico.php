<?php

return [
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/'),

    'receipts' => [
        'disk' => env('RECEIPTS_DISK', 'local'),
        's3_bucket_owner_enforced' => (bool) env('RECEIPTS_S3_BUCKET_OWNER_ENFORCED', false),
        // Phase 1: read receipts in a queue job instead of the HTTP request. Requires a running
        // queue worker and scheduler; leave off until both run in the environment.
        'async_extraction' => (bool) env('RECEIPTS_ASYNC_EXTRACTION', false),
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
        // Retries of a queued extraction, only for temporary failures (rate limit, time-out, provider error).
        'max_attempts' => 3,
        'retry_delays' => [30, 120],
        // Prices in micro-dollars (1/1,000,000 USD) per million tokens, from the provider's price list
        // for OPENAI_MODEL. Unset means tokens are recorded but cost stays empty.
        'price_input_micros_per_million' => env('OPENAI_PRICE_INPUT_MICROS_PER_MILLION'),
        'price_output_micros_per_million' => env('OPENAI_PRICE_OUTPUT_MICROS_PER_MILLION'),
    ],
];
