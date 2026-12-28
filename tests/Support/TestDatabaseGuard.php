<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use RuntimeException;

/**
 * Impide que las pruebas usen una base de datos que no sea de prueba.
 *
 * De forma predeterminada solo se permite SQLite en memoria. Con SENTINEL_TEST_DATABASE=mariadb se
 * permite, en su lugar, una única base local de MariaDB: `sentinel_testing`.
 *
 * Comprueba la configuración efectiva, venga de los archivos, del entorno o de la caché de Laravel.
 */
final class TestDatabaseGuard
{
    /** Nombre de la base y del usuario de pruebas. Nunca coincide con la base de desarrollo. */
    public const string MARIADB_NAME = 'sentinel_testing';

    public static function usesMariaDb(): bool
    {
        return getenv('SENTINEL_TEST_DATABASE') === 'mariadb';
    }

    /** Actúa al cargar la configuración, antes de que exista una conexión. */
    public static function protect(Application $app): void
    {
        $app->make('events')->listen(
            'bootstrapped: '.LoadConfiguration::class,
            fn () => self::enforce($app->make('config')),
        );
    }

    /** @throws RuntimeException si la configuración no es segura para pruebas */
    public static function enforce(Repository $config, ?bool $mariaDb = null): void
    {
        $mariaDb ??= self::usesMariaDb();
        $default = $config->get('database.default');
        $name = is_string($default) ? $default : '';
        $connection = $config->get("database.connections.{$name}");
        $connection = is_array($connection) ? $connection : [];

        $problem = match (true) {
            $config->get('app.env') !== 'testing' => 'el entorno no es "testing"',
            array_filter(array_intersect_key($connection, array_flip(['url', 'read', 'write', 'unix_socket']))) !== [] => "la conexión \"{$name}\" define un destino alternativo",
            $mariaDb => self::mariaDbProblem($name, $connection),
            ($connection['driver'] ?? null) !== 'sqlite' => "la conexión \"{$name}\" no usa SQLite",
            ($connection['database'] ?? null) !== ':memory:' => "la conexión \"{$name}\" no está en memoria",
            default => null,
        };

        if ($problem !== null) {
            throw new RuntimeException(
                "Pruebas detenidas para proteger tus datos: {$problem}. "
                .'Solo se permite SQLite en memoria o la base de integración "'.self::MARIADB_NAME.'". Si la configuración está en caché, ejecuta "php artisan config:clear".'
            );
        }

        // Cualquier otra conexión deja de existir: usarla por error falla en lugar de conectarse.
        $config->set('database.connections', [$name => $connection]);
    }

    /** @param  array<mixed>  $connection */
    private static function mariaDbProblem(string $name, array $connection): ?string
    {
        return match (true) {
            ($connection['driver'] ?? null) !== 'mariadb' => "la conexión \"{$name}\" no usa MariaDB",
            ($connection['host'] ?? null) !== '127.0.0.1' => "la conexión \"{$name}\" no es local",
            ($connection['database'] ?? null) !== self::MARIADB_NAME,
            ($connection['username'] ?? null) !== self::MARIADB_NAME => "la conexión \"{$name}\" no usa la base de pruebas",
            default => null,
        };
    }
}
