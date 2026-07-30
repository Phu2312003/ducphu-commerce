<?php

declare(strict_types=1);

return [
    'name' => env('APP_NAME', 'DucPhu Commerce'),
    'env' => env('APP_ENV', 'local'),
    'debug' => (bool) env('APP_DEBUG', false),
    'url' => env('APP_URL', 'http://localhost:8000'),
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),
    'cors_origin' => env('CORS_ORIGIN', 'http://localhost:5173'),
    'jwt_secret' => env('JWT_SECRET', ''),
    'jwt_ttl' => (int) env('JWT_TTL', 86400),
    'qr_provider' => env('QR_PROVIDER', 'vietqr_quick_link'),
];
