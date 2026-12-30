<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | TinyASR Server URL
    |--------------------------------------------------------------------------
    | Base URL of your self-hosted tinyasr HTTP server (see server/).
    */
    'base_url' => env('TINYASR_BASE_URL', 'http://127.0.0.1:8090'),

    /*
    |--------------------------------------------------------------------------
    | Optional API Key
    |--------------------------------------------------------------------------
    | If set, sent as `Authorization: Bearer <key>` on every request.
    */
    'api_key' => env('TINYASR_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Default Language & Beam Width
    |--------------------------------------------------------------------------
    | Default language code (`fa` for Persian). Beam width: 4 = best accuracy,
    | 1 = greedy (fastest).
    */
    'language' => env('TINYASR_LANGUAGE', 'fa'),
    'beam' => (int) env('TINYASR_BEAM', 4),

    /*
    |--------------------------------------------------------------------------
    | HTTP Timeout & Retries
    |--------------------------------------------------------------------------
    */
    'timeout' => (int) env('TINYASR_TIMEOUT', 120),
    'connect_timeout' => (int) env('TINYASR_CONNECT_TIMEOUT', 5),
    'retry_times' => (int) env('TINYASR_RETRY_TIMES', 2),
    'retry_sleep_ms' => (int) env('TINYASR_RETRY_SLEEP_MS', 300),

    /*
    |--------------------------------------------------------------------------
    | Queue Settings
    |--------------------------------------------------------------------------
    */
    'queue' => env('TINYASR_QUEUE', 'default'),
];
