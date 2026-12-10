<?php

// Production origins (e.g. https://mynumico.com) come from CORS_ALLOWED_ORIGINS, comma-separated.
$origins = array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))));

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => array_values(array_unique(array_merge($origins, [
        'http://localhost:5173',
        'http://localhost:5174',
        'http://127.0.0.1:5173',
        'http://127.0.0.1:5174',
    ]))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    // Lets the browser read the filename of export downloads.
    'exposed_headers' => ['Content-Disposition'],
    'max_age' => 0,
    'supports_credentials' => true,
];