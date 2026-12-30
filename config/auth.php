<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;

// Decisiones en docs/adr/0002-sesion-web-mismo-origen.md.
return [
    'defaults' => ['guard' => 'web'],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    'providers' => [
        // Solo encuentra cuentas activas y activadas (IdentityServiceProvider).
        'users' => [
            'driver' => 'active-users',
            'model' => User::class,
        ],
    ],
];
