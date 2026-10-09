<?php

/*
 * CORS for the Flutter Web build (TASK-037): the browser app is served from another origin than the API.
 * Authentication is by Bearer token (no cookies), so credentials are off. In production set
 * CORS_ALLOWED_ORIGINS to the exact web origin(s), e.g. "https://pos.example.com".
 */
return [
    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    // Comma separated list; "*" (development default) allows any origin.
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', '*'))))),

    'allowed_origins_patterns' => [],

    // Authorization, Content-Type, Accept, Idempotency-Key, X-Company-Id …
    'allowed_headers' => ['*'],

    // Headers the browser app may read from responses.
    'exposed_headers' => ['Idempotent-Replayed', 'Content-Disposition'],

    // Browsers may cache the preflight answer for 10 minutes.
    'max_age' => 600,

    'supports_credentials' => false,
];
