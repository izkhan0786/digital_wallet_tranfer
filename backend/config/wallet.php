<?php

return [
    'instant_limit' => (float) env('WALLET_INSTANT_LIMIT', 50000),
    'daily_limit' => (float) env('WALLET_DAILY_LIMIT', 200000),
    'pending_expiry_minutes' => (int) env('WALLET_PENDING_EXPIRY_MINUTES', 15),
    'currency' => env('WALLET_CURRENCY', 'PKR'),

    'jwt' => [
        'secret' => env('JWT_SECRET', env('APP_KEY')),
        'ttl_minutes' => (int) env('JWT_TTL_MINUTES', 60),
        'algo' => 'HS256',
    ],

    'admin_allowed_ips' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('ADMIN_ALLOWED_IPS', '127.0.0.1,::1'))
    ))),

    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),
];
