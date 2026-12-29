<?php

declare(strict_types=1);

return [
    'use' => 'default',
    'prefix' => env('REDIS_PREFIX', 'sentinel-').'horizon:',
    'middleware' => [],

    // Segundos de espera a partir de los que una cola se considera demorada.
    'waits' => ['redis:default' => 60],

    // Minutos que se conserva el historial en Redis.
    'trim' => [
        'recent' => 60,
        'pending' => 60,
        'completed' => 60,
        'recent_failed' => 10080,
        'failed' => 10080,
        'monitored' => 10080,
    ],

    // Al detenerse espera a que termine el job en curso.
    'fast_termination' => false,
    'memory_limit' => 64,

    'defaults' => [
        'general' => [
            'connection' => 'redis',
            'queue' => ['default'],
            'balance' => 'auto',
            'maxProcesses' => 3,
            'memory' => 128,
            'tries' => 3,
            'backoff' => [10, 60],
            // Menor que retry_after (90 s) y que stop_grace_period (75 s): un job no se ejecuta dos veces ni se corta.
            'timeout' => 60,
        ],
    ],

    'environments' => [
        '*' => ['general' => []],
    ],
];
