<?php

return [
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/'),

    // Phase 7: switches off every rule and payment suggestion for all users at once.
    'autopilot' => ['enabled' => (bool) env('AUTOPILOT_ENABLED', true)],

    // Receives operator warnings (stuck tasks, AI budget). Empty: only the critical log line.
    'alert_email' => env('ALERT_EMAIL'),

    'receipts' => [
        'disk' => env('RECEIPTS_DISK', 'local'),
        's3_bucket_owner_enforced' => (bool) env('RECEIPTS_S3_BUCKET_OWNER_ENFORCED', false),
        // Second private disk for a nightly copy of the original files. Empty: no backup.
        'backup_disk' => env('RECEIPTS_BACKUP_DISK'),
        // Phase 1: read receipts in a queue job instead of the HTTP request. Requires a running
        // queue worker and scheduler; leave off until both run in the environment.
        'async_extraction' => (bool) env('RECEIPTS_ASYNC_EXTRACTION', false),
    ],

    // Phase 6: receipts forwarded by e-mail to bon-<token>@<domain>, received by Resend.
    // Without a domain and a webhook secret or polling, the feature stays off; the webhook
    // answers 404 without a secret.
    'inbound' => [
        'domain' => strtolower((string) env('INBOUND_EMAIL_DOMAIN', '')),
        'webhook_secret' => env('RESEND_INBOUND_WEBHOOK_SECRET', ''),
        // Without a webhook slot (Resend free plan): fetch received mail every minute instead.
        'poll' => (bool) env('INBOUND_EMAIL_POLL', false),
        // Needs read access to received e-mails; falls back to the sending key.
        'api_key' => env('RESEND_INBOUND_API_KEY', env('RESEND_KEY', '')),
        'daily_limit' => (int) env('INBOUND_EMAIL_DAILY_LIMIT', 50),
        'max_attachments' => 10,
    ],

    'ai' => [
        // Hard caps on assistant attempts only (calendar day/month, Europe/Amsterdam).
        'chat_limits' => [
            'account' => ['day' => (int) env('AI_CHAT_ACCOUNT_DAY', 10), 'month' => (int) env('AI_CHAT_ACCOUNT_MONTH', 50)],
            'shared' => ['day' => (int) env('AI_CHAT_SHARED_DAY', 100), 'month' => (int) env('AI_CHAT_SHARED_MONTH', 500)],
        ],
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
        // Warn the operator at 80% of this monthly amount in micro-dollars. Needs both prices above.
        'monthly_budget_micros' => env('AI_MONTHLY_BUDGET_MICROS'),
    ],
];
