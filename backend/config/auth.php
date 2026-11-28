<?php

declare(strict_types=1);

use App\Models\Customer;

// One kind of account: the customer. The SPA signs in through the session guard (Sanctum's
// stateful mode); there are no API tokens and no password resets (decision 27).
return [
    'defaults' => [
        'guard' => 'web',
        'passwords' => 'customers',
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'customers',
        ],
    ],

    'providers' => [
        'customers' => [
            'driver' => 'eloquent',
            'model' => Customer::class,
        ],
    ],

    'passwords' => [],

    'password_timeout' => 10_800,
];
