<?php

/*
 * Filament admin panel settings (ADR-032). Live updates: the browser connects to Reverb with Laravel Echo and
 * subscribes to the same private channels as the apps, authorised by the admin's web session through
 * POST /broadcasting/auth (routes/web.php). Without Reverb (BROADCAST_CONNECTION is not `reverb`) this stays
 * null and Filament loads no Echo; the pages keep refreshing by polling.
 */
return [
    'broadcasting' => [
        'echo' => env('BROADCAST_CONNECTION') === 'reverb' && env('REVERB_APP_KEY') ? [
            'broadcaster' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            // The browser's address of Reverb (may differ from the host the server uses to publish).
            'wsHost' => env('REVERB_BROWSER_HOST', env('REVERB_HOST', 'localhost')),
            'wsPort' => (int) env('REVERB_BROWSER_PORT', env('REVERB_PORT', 8080)),
            'wssPort' => (int) env('REVERB_BROWSER_PORT', env('REVERB_PORT', 443)),
            'forceTLS' => env('REVERB_BROWSER_SCHEME', env('REVERB_SCHEME', 'https')) === 'https',
            'enabledTransports' => ['ws', 'wss'],
            'authEndpoint' => '/broadcasting/auth',
        ] : null,
    ],
];
