<?php

return [
    /*
    |--------------------------------------------------------------------------
    | HTTP CORS Configuration
    |--------------------------------------------------------------------------
    |
    | Configure CORS so that the admin frontend (Vite dev server) can talk to
    | the Laravel API with credentials (cookies) enabled. We must not use "*"
    | for allowed_origins when supports_credentials is true.
    |
    */

    'cors' => [
        // Include API routes and Sanctum's CSRF endpoint
        'paths' => ['api/*', 'sanctum/csrf-cookie'],

        'allowed_methods' => ['*'],

        // Local admin frontend origin; can be extended for staging/production.
        'allowed_origins' => [
            env('FRONTEND_URL', 'http://localhost:5173'),
            env('ADMIN_FRONTEND_URL', 'http://localhost:5174'),
            env('API_URL', 'http://localhost/blocpoint/blocpoint-api/public'),
        ],

        'allowed_origins_patterns' => [],

        'allowed_headers' => ['*'],

        'exposed_headers' => [],

        'max_age' => 0,

        // Required when using cookies / withCredentials on the frontend
        'supports_credentials' => true,
    ],
];


