<?php

return [
    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_filter(explode(',', (string) env('FRONTEND_URLS', 'http://localhost:5173,http://127.0.0.1:5173'))),

    // In local/testing the Vite dev server may land on any localhost port when
    // 5173 is busy, so accept http(s)://localhost|127.0.0.1 on any port. Production
    // relies solely on the explicit FRONTEND_URLS allow-list above.
    'allowed_origins_patterns' => in_array((string) env('APP_ENV'), ['local', 'testing'], true)
        ? ['#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#']
        : [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,
];
