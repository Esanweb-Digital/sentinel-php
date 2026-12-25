<?php

declare(strict_types=1);

return [
    'url' => env('SENTINEL_URL', ''),
    'key' => env('SENTINEL_API_KEY', ''),
    'environment' => env('SENTINEL_ENVIRONMENT', env('APP_ENV', 'production')),
    'release' => env('SENTINEL_RELEASE'),
];
