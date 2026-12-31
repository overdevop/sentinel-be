<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Tests\Support\TestDatabaseGuard;
use Tests\Support\TestServicesGuard;

// Estas pruebas describen el modo predeterminado, con SQLite. test:integration las omite.
pest()->group('sqlite');

function integrationConfig(): Repository
{
    $redis = ['host' => '127.0.0.1', 'username' => null, 'password' => 'sentinel_testing', 'port' => '16379'];

    $mariaDb = [
        'driver' => 'mariadb',
        'host' => '127.0.0.1',
        'port' => '13306',
        'database' => 'sentinel_testing',
        'username' => 'sentinel_testing',
        'unix_socket' => '',
    ];

    return new Repository([
        'app' => ['env' => 'testing'],
        'cache' => [
            'default' => 'redis',
            'stores' => [
                'redis' => ['driver' => 'redis', 'connection' => 'cache', 'lock_connection' => 'default'],
                'otra' => ['driver' => 'redis', 'connection' => 'otra'],
            ],
            'prefix' => 'sentinel-testing-cache-',
        ],
        'database' => [
            'default' => 'mariadb',
            'connections' => ['mariadb' => $mariaDb, 'migrations' => [...$mariaDb, 'username' => 'sentinel_testing_migrations']],
            'redis' => [
                'client' => 'phpredis',
                'options' => ['cluster' => 'redis', 'prefix' => 'sentinel-testing-0a1b2c3d-', 'persistent' => false],
                'default' => [...$redis, 'database' => '15'],
                'cache' => [...$redis, 'database' => '14'],
            ],
        ],
        'queue' => [
            'default' => 'redis',
            'connections' => [
                'redis' => ['driver' => 'redis', 'connection' => 'default', 'queue' => 'sentinel-testing'],
                'otra' => ['driver' => 'redis', 'connection' => 'default', 'queue' => 'default'],
            ],
            'batching' => ['database' => 'mariadb'],
            'failed' => ['database' => 'mariadb'],
        ],
        'session' => ['driver' => 'redis', 'connection' => 'default', 'store' => null],
    ]);
}

it('acepta los servicios de prueba y elimina los demás', function (): void {
    $config = integrationConfig();

    TestDatabaseGuard::enforce($config, mariaDb: true);

    expect($config->get('queue.connections'))->toHaveKeys(['redis'])->toHaveCount(1)
        ->and($config->get('cache.stores'))->toHaveKeys(['redis'])->toHaveCount(1);
});

it('rechaza cualquier servicio que no sea de prueba', function (array $changes, string $reason): void {
    $config = integrationConfig();
    $config->set($changes);

    expect(fn () => TestDatabaseGuard::enforce($config, mariaDb: true))->toThrow(RuntimeException::class, $reason);
})->with([
    'servidor de Redis' => [['database.redis.default.host' => 'redis.example.com'], 'Redis no es el de prueba'],
    'puerto de Redis' => [['database.redis.default.port' => '6379'], 'Redis no es el de prueba'],
    'base de Redis' => [['database.redis.default.database' => '0'], 'Redis no es el de prueba'],
    'base de la caché' => [['database.redis.cache.database' => '1'], 'Redis no es el de prueba'],
    'contraseña de Redis' => [['database.redis.cache.password' => null], 'Redis no es el de prueba'],
    'URL de Redis' => [['database.redis.default.url' => 'redis://ejemplo'], 'Redis no es el de prueba'],
    'conexión adicional' => [['database.redis.otra' => ['host' => 'ejemplo']], 'Redis no es el de prueba'],
    'clúster' => [['database.redis.clusters' => ['default' => []]], 'Redis no es el de prueba'],
    'cliente' => [['database.redis.client' => 'predis'], 'Redis no usa PhpRedis'],
    'prefijo de desarrollo' => [['database.redis.options.prefix' => 'sentinel-'], 'Redis no usa un prefijo de prueba'],
    'opción adicional' => [['database.redis.options.replication' => 'sentinel'], 'Redis no usa un prefijo de prueba'],
    'nombre de cola' => [['queue.connections.redis.queue' => 'default'], 'la cola no es de prueba'],
    'conexión de cola' => [['queue.connections.redis.connection' => 'otra'], 'la cola no es de prueba'],
    'motor de cola' => [['queue.default' => 'sqs'], 'la cola no es de prueba'],
    'almacén de caché' => [['cache.default' => 'otra'], 'la caché no es de prueba'],
    'conexión de caché' => [['cache.stores.redis.connection' => 'otra'], 'la caché no es de prueba'],
    'prefijo de caché' => [['cache.prefix' => 'sentinel-cache-'], 'la caché no es de prueba'],
    'motor de sesión' => [['session.driver' => 'database'], 'las sesiones no son de prueba'],
    'conexión de sesión' => [['session.connection' => 'otra'], 'las sesiones no son de prueba'],
    'almacén de sesión' => [['session.store' => 'otra'], 'las sesiones usan otro almacén'],
    'trabajos fallidos' => [['queue.failed.database' => 'otra'], 'los trabajos fallidos'],
    'trabajos por lotes' => [['queue.batching.database' => 'otra'], 'los trabajos fallidos'],
    'base de MariaDB' => [['database.connections.mariadb.database' => 'sentinel'], 'no usa la base de pruebas'],
    'usuario de MariaDB' => [['database.connections.mariadb.username' => 'root'], 'no usa la base de pruebas'],
    'servidor de MariaDB' => [['database.connections.mariadb.host' => 'db.example.com'], 'no usa el servidor de pruebas'],
    'socket de MariaDB' => [['database.connections.mariadb.unix_socket' => '/tmp/otro.sock'], 'destino alternativo'],
    'base de las migraciones' => [['database.connections.migrations.database' => 'sentinel'], 'no usa la base de pruebas'],
    'usuario de las migraciones' => [['database.connections.migrations.username' => 'root'], 'no usa la base de pruebas'],
    'servidor de las migraciones' => [['database.connections.migrations.host' => 'db.example.com'], 'no usa el servidor de pruebas'],
    'URL de las migraciones' => [['database.connections.migrations.url' => 'mariadb://ejemplo'], 'destino alternativo'],
    'motor de base de datos' => [['database.connections.mariadb.driver' => 'sqlite'], 'no usa MariaDB'],
    'entorno' => [['app.env' => 'production'], 'el entorno no es "testing"'],
    'puerto de MariaDB' => [['database.connections.mariadb.port' => '3306'], 'no usa el servidor de pruebas'],
]);

it('con SQLite no permite servicios externos', function (string $key): void {
    $config = new Repository(config()->all());
    $config->set($key, 'redis');

    expect(fn () => TestDatabaseGuard::enforce($config, mariaDb: false))->toThrow(RuntimeException::class);
})->with(['queue.default', 'cache.default', 'session.driver']);

it('con SQLite, Redis deja de estar disponible', function (): void {
    expect(config('database.redis'))->toBe([])
        ->and(fn () => Redis::connection())->toThrow(InvalidArgumentException::class)
        ->and(fn () => Cache::store('redis'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Queue::connection('redis'))->toThrow(InvalidArgumentException::class);
});

it('usa un prefijo distinto en cada ejecución', function (): void {
    expect(TestServicesGuard::redisPrefix())->not->toBe(TestServicesGuard::redisPrefix());
});
