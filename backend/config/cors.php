<?php

declare(strict_types=1);

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie', 'up'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_filter(
        array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', 'http://app.pos-birria.localhost')))
    ),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [
        'X-Correlation-ID',
        'ETag',
        'Location',
        'Link',
        'Retry-After',
        'X-Idempotent-Replayed',
    ],

    'max_age' => 3600,

    'supports_credentials' => true,
];
