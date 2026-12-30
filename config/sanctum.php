<?php

declare(strict_types=1);

use App\Http\Middleware\RequireCsrfToken;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

// Sesión del navegador en un mismo origen. No se emiten tokens (docs/adr/0002).
return [
    'stateful' => explode(',', (string) env('SANCTUM_STATEFUL_DOMAINS', 'localhost:8080,127.0.0.1:8080')),

    'guard' => ['web'],

    'middleware' => [
        // Si la contraseña cambia, las sesiones anteriores dejan de ser válidas.
        'authenticate_session' => AuthenticateSession::class,
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => RequireCsrfToken::class,
    ],
];
