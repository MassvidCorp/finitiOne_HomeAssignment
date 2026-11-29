<?php

declare(strict_types=1);

return [
    // Keys identifying client apps (X-Api-Key). The SPA's key ships in its bundle, so it is an
    // app identifier, not a user secret. Comma-separated in API_KEYS.
    'api_keys' => array_values(array_filter(array_map('trim', explode(',', (string) env('API_KEYS', ''))))),

    'rate_limit_per_minute' => (int) env('API_RATE_LIMIT_PER_MINUTE', 120),

    // Bounds every order-tree bulk insert below SQL Server's 2,100-parameter limit.
    'cart' => [
        'max_lines' => 100,
        'max_quantity' => 999,
    ],

    'currency' => 'ILS',

    'catalog' => [
        'page_size' => 24,
    ],

    // How many other vendors an item's price comparison lists (quote and order).
    'comparison' => [
        'max_alternatives' => 3,
    ],

    'orders' => [
        'page_size' => 10,
    ],

    // Failed sign-ins allowed per email + IP before a lockout, and the lockout in seconds.
    'login' => [
        'max_attempts' => 5,
        'decay_seconds' => 60,
    ],

    // Seconds. Prices are rebuilt on write, so their TTL is only a safety net. first_page holds
    // product ids only: a new product can take that long to appear on a landing page.
    'cache_ttl' => [
        'product' => 86_400,
        'categories' => 3_600,
        'first_page' => 60,
        'customer' => 600,
        'discounts' => 3_600,
        'order' => 86_400,
        'idempotency' => 86_400,
    ],
];
