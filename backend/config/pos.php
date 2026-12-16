<?php

declare(strict_types=1);

return [
    'bootstrap_admin' => [
        'name' => env('POS_BOOTSTRAP_ADMIN_NAME', 'Administrador POS'),
        'email' => env('POS_BOOTSTRAP_ADMIN_EMAIL', ''),
        'password' => env('POS_BOOTSTRAP_ADMIN_PASSWORD', ''),
        'pin' => env('POS_BOOTSTRAP_ADMIN_PIN', ''),
    ],
];
