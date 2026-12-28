<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use RuntimeException;

/**
 * Impide que las pruebas usen una base de datos que no sea SQLite en memoria.
 *
 * Comprueba la configuración efectiva, venga de los archivos, del entorno o de la caché de Laravel.
 */
final class TestDatabaseGuard
{
    /** Actúa al cargar la configuración, antes de que exista una conexión. */
    public static function protect(Application $app): void
    {
        $app->make('events')->listen(
            'bootstrapped: '.LoadConfiguration::class,
            fn () => self::enforce($app->make('config')),
        );
    }

    /** @throws RuntimeException si la configuración no es segura para pruebas */
    public static function enforce(Repository $config): void
    {
        $default = $config->get('database.default');
        $name = is_string($default) ? $default : '';
        $connection = $config->get("database.connections.{$name}");
        $connection = is_array($connection) ? $connection : [];

        $problem = match (true) {
            $config->get('app.env') !== 'testing' => 'el entorno no es "testing"',
            ($connection['driver'] ?? null) !== 'sqlite' => "la conexión \"{$name}\" no usa SQLite",
            ($connection['database'] ?? null) !== ':memory:' => "la conexión \"{$name}\" no está en memoria",
            array_filter(array_intersect_key($connection, array_flip(['url', 'read', 'write']))) !== [] => "la conexión \"{$name}\" define un destino alternativo",
            default => null,
        };

        if ($problem !== null) {
            throw new RuntimeException(
                "Pruebas detenidas para proteger tus datos: {$problem}. "
                .'Solo se permite SQLite en memoria. Si la configuración está en caché, ejecuta "php artisan config:clear".'
            );
        }

        // Cualquier otra conexión deja de existir: usarla por error falla en lugar de conectarse.
        $config->set('database.connections', [$name => $connection]);
    }
}
