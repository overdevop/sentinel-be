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
 * Comprueba la configuración efectiva. Una configuración en caché se rechaza siempre, aunque parezca
 * segura. TestServicesGuard aplica el mismo criterio a Redis, colas, caché y sesiones.
 */
final class TestDatabaseGuard
{
    /** Nombre de la base y del usuario de pruebas. Nunca coincide con la base de desarrollo. */
    public const string MARIADB_NAME = 'sentinel_testing';

    /** Cuenta que crea las tablas. Las pruebas usan la otra, con los permisos de la aplicación. */
    public const string MARIADB_MIGRATIONS_NAME = 'sentinel_testing_migrations';

    public static function usesMariaDb(): bool
    {
        return getenv('SENTINEL_TEST_DATABASE') === 'mariadb';
    }

    /** Actúa al cargar la configuración, antes de que exista una conexión. */
    public static function protect(Application $app): void
    {
        $app->make('events')->listen(
            'bootstrapped: '.LoadConfiguration::class,
            function () use ($app): void {
                if ($app->make('config_loaded_from_cache') === true) {
                    self::stop('hay una configuración en caché');
                }

                self::enforce($app->make('config'));
            },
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
        $migrations = $config->get('database.connections.migrations');
        $migrations = is_array($migrations) ? $migrations : [];

        $problem = match (true) {
            $config->get('app.env') !== 'testing' => 'el entorno no es "testing"',
            self::hasAlternative($connection) => "la conexión \"{$name}\" define un destino alternativo",
            $mariaDb && self::hasAlternative($migrations) => 'la conexión "migrations" define un destino alternativo',
            $mariaDb => self::mariaDbProblem($name, $connection, self::MARIADB_NAME) ?? self::mariaDbProblem('migrations', $migrations, self::MARIADB_MIGRATIONS_NAME),
            ($connection['driver'] ?? null) !== 'sqlite' => "la conexión \"{$name}\" no usa SQLite",
            ($connection['database'] ?? null) !== ':memory:' => "la conexión \"{$name}\" no está en memoria",
            default => null,
        };
        $problem ??= TestServicesGuard::problem($config, $mariaDb);

        if ($problem !== null) {
            self::stop($problem);
        }

        // Cualquier otra conexión deja de existir: usarla por error falla en lugar de conectarse.
        $config->set('database.connections', [$name => $connection, ...($mariaDb ? ['migrations' => $migrations] : [])]);
        TestServicesGuard::restrict($config, $mariaDb);
    }

    private static function stop(string $problem): never
    {
        throw new RuntimeException(
            "Pruebas detenidas para proteger tus datos: {$problem}. "
            .'Solo se permiten SQLite en memoria o los servicios desechables de compose.testing.yaml. '
            .'Si la configuración está en caché, ejecuta "php artisan config:clear".'
        );
    }

    /** @param  array<mixed>  $connection */
    private static function hasAlternative(array $connection): bool
    {
        return array_filter(array_intersect_key($connection, array_flip(['url', 'read', 'write', 'unix_socket']))) !== [];
    }

    /** @param  array<mixed>  $connection */
    private static function mariaDbProblem(string $name, array $connection, string $username): ?string
    {
        return match (true) {
            ($connection['driver'] ?? null) !== 'mariadb' => "la conexión \"{$name}\" no usa MariaDB",
            ($connection['host'] ?? null) !== '127.0.0.1',
            ($connection['port'] ?? null) !== TestServicesGuard::MARIADB_PORT => "la conexión \"{$name}\" no usa el servidor de pruebas",
            ($connection['database'] ?? null) !== self::MARIADB_NAME,
            ($connection['username'] ?? null) !== $username => "la conexión \"{$name}\" no usa la base de pruebas",
            default => null,
        };
    }
}
