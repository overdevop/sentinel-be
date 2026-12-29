<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Foundation\Application;

/** Crea la aplicación de prueba con sus protecciones, antes de cargar la configuración. */
final class TestApplication
{
    public static function create(): Application
    {
        /** @var Application $app */
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';

        // Las pruebas no leen archivos de entorno, tampoco .env.testing: podrían apuntar a otros servicios.
        $app->useEnvironmentPath(__DIR__);
        $app->loadEnvironmentFrom('sin-archivo-de-entorno');

        TestDatabaseGuard::protect($app);

        return $app;
    }
}
