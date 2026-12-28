<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

/*
 * Las pruebas borran y recrean tablas. Por eso ignoran la configuración de la terminal o del
 * contenedor: primero se descartan sus variables y luego se fijan las de prueba. Se hace aquí
 * porque Laravel lee $_SERVER antes que los valores <env> de phpunit.xml.
 */
$inherited = '/^(APP|CACHE|DB|LOG|QUEUE|REDIS|SESSION)_/';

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

foreach ($testing as $name => $value) {
    putenv("{$name}={$value}");
    $_ENV[$name] = $_SERVER[$name] = $value;
}
