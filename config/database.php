<?php

declare(strict_types=1);

return [
    'default' => env('DB_CONNECTION', 'mariadb'),

    'connections' => [
        'mariadb' => [
            'driver' => 'mariadb',
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'sentinel'),
            'username' => env('DB_USERNAME', 'sentinel'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => 'InnoDB',
            'timezone' => '+00:00',
        ],

        // Cuenta que modifica la estructura. La API, el worker y el scheduler no reciben su credencial.
        'migrations' => [
            'driver' => 'mariadb',
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'sentinel'),
            'username' => env('DB_MIGRATIONS_USERNAME', ''),
            'password' => env('DB_MIGRATIONS_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => 'InnoDB',
            'timezone' => '+00:00',
        ],

        // Solo para pruebas que no dependen del motor de base de datos.
        'sqlite' => [
            'driver' => 'sqlite',
            'database' => env('DB_DATABASE', ':memory:'),
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
    ],

    /*
     * Lo único que la aplicación puede hacer en cada tabla. Toda tabla nueva se declara aquí: sin permisos
     * declarados, sentinel:sync-database-privileges falla y la aplicación no accede a ella.
     */
    'privileges' => [
        // Un enlace usado o revocado se elimina. Su historia queda en la auditoría.
        'activation_tokens' => ['SELECT', 'INSERT', 'UPDATE', 'DELETE'],
        // Solo se añaden registros: ninguno se modifica ni se elimina.
        'audit_entries' => ['SELECT', 'INSERT'],
        'failed_jobs' => ['SELECT', 'INSERT', 'UPDATE', 'DELETE'],
        'job_batches' => ['SELECT', 'INSERT', 'UPDATE', 'DELETE'],
        // Nada de esto se elimina: se desactiva (docs/adr/0004).
        'memberships' => ['SELECT', 'INSERT', 'UPDATE'],
        'organizations' => ['SELECT', 'INSERT', 'UPDATE'],
        'platform_administrators' => ['SELECT', 'INSERT', 'UPDATE'],
        'users' => ['SELECT', 'INSERT', 'UPDATE'],
        // Para saber si hay migraciones pendientes.
        'migrations' => ['SELECT'],
    ],

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    'redis' => [
        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => 'redis',
            'prefix' => env('REDIS_PREFIX', 'sentinel-'),
            'persistent' => false,
        ],

        'default' => [
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
        ],

        'cache' => [
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
        ],
    ],
];
