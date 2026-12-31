<?php

declare(strict_types=1);

use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Tests\Support\TestApplication;
use Tests\Support\TestDatabaseGuard;
use Tests\Support\TestServicesGuard;

require dirname(__DIR__).'/vendor/autoload.php';

/*
 * Las pruebas borran y recrean tablas. Por eso ignoran la configuración de la terminal o del
 * contenedor: primero se descartan sus variables y luego se fijan las de prueba. Se hace aquí
 * porque Laravel lee $_SERVER antes que los valores <env> de phpunit.xml.
 *
 * APP_CONFIG_CACHE se conserva: si apunta a una configuración en caché, la comprobación final la rechaza.
 */
$inherited = '/^(?!APP_CONFIG_CACHE$)(APP|CACHE|DB|LOG|QUEUE|REDIS|SANCTUM|SESSION)_/';

foreach (array_keys(getenv() + $_ENV + $_SERVER) as $name) {
    if (preg_match($inherited, (string) $name) === 1) {
        putenv((string) $name);
        unset($_ENV[$name], $_SERVER[$name]);
    }
}

$testing = [
    'APP_ENV' => 'testing',
    // Clave pública, válida solo para pruebas.
    'APP_KEY' => 'sentinel-clave-solo-para-pruebas',
    'CACHE_STORE' => 'array',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => ':memory:',
    'LOG_CHANNEL' => 'null',
    'QUEUE_CONNECTION' => 'sync',
    'SESSION_DRIVER' => 'array',
];

/*
 * Las pruebas de integración usan los servicios desechables de compose.testing.yaml. Son valores fijos:
 * no se pueden cambiar desde el entorno.
 */
if (TestDatabaseGuard::usesMariaDb()) {
    $testing = [
        ...$testing,
        'CACHE_PREFIX' => TestServicesGuard::CACHE_PREFIX,
        'CACHE_STORE' => 'redis',
        'DB_CONNECTION' => 'mariadb',
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => TestServicesGuard::MARIADB_PORT,
        'DB_DATABASE' => TestDatabaseGuard::MARIADB_NAME,
        'DB_USERNAME' => TestDatabaseGuard::MARIADB_NAME,
        'DB_PASSWORD' => TestDatabaseGuard::MARIADB_NAME,
        'DB_MIGRATIONS_USERNAME' => TestDatabaseGuard::MARIADB_MIGRATIONS_NAME,
        'DB_MIGRATIONS_PASSWORD' => TestDatabaseGuard::MARIADB_MIGRATIONS_NAME,
        'QUEUE_CONNECTION' => 'redis',
        'REDIS_HOST' => '127.0.0.1',
        'REDIS_PORT' => TestServicesGuard::REDIS_PORT,
        'REDIS_PASSWORD' => TestServicesGuard::REDIS_PASSWORD,
        'REDIS_DB' => TestServicesGuard::REDIS_DATABASES['default'],
        'REDIS_CACHE_DB' => TestServicesGuard::REDIS_DATABASES['cache'],
        'REDIS_PREFIX' => TestServicesGuard::redisPrefix(),
        'REDIS_QUEUE' => TestServicesGuard::QUEUE,
        'SESSION_DRIVER' => 'redis',
    ];
}

foreach ($testing as $name => $value) {
    putenv("{$name}={$value}");
    $_ENV[$name] = $_SERVER[$name] = $value;
}

/*
 * Comprobación previa: si la configuración efectiva no es segura, la ejecución termina aquí, antes de
 * la primera prueba. Tests\TestCase la repite en cada aplicación, por si se omite este archivo.
 */
(static function (): void {
    try {
        TestApplication::create()->bootstrapWith([LoadEnvironmentVariables::class, LoadConfiguration::class]);
    } catch (RuntimeException $exception) {
        fwrite(STDERR, PHP_EOL.$exception->getMessage().PHP_EOL);

        exit(1);
    }
})();
