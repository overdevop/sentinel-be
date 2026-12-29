<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Contracts\Config\Repository;

/**
 * Impide que las pruebas usen Redis, colas, caché o sesiones que no sean de prueba.
 *
 * Un worker de prueba conectado a otro Redis consumiría trabajos ajenos. Por eso se exigen destinos
 * exactos, en lugar de buscar valores peligrosos, y se elimina todo lo que no se usa.
 */
final class TestServicesGuard
{
    /** Puertos propios: nunca coinciden con los de un servicio de desarrollo. */
    public const string MARIADB_PORT = '13306';

    public const string REDIS_PORT = '16379';

    public const string REDIS_PASSWORD = 'sentinel_testing';

    public const string QUEUE = 'sentinel-testing';

    public const string CACHE_PREFIX = 'sentinel-testing-cache-';

    /** Redis: una base para colas, sesiones y bloqueos, y otra para la caché. */
    public const array REDIS_DATABASES = ['default' => '15', 'cache' => '14'];

    private const string REDIS_PREFIX = '/^sentinel-testing-[0-9a-f]{8}-$/D';

    /** Prefijo distinto en cada ejecución, para que dos simultáneas no compartan claves. */
    public static function redisPrefix(): string
    {
        return 'sentinel-testing-'.bin2hex(random_bytes(4)).'-';
    }

    /** Motivo por el que la configuración no es segura, o null si lo es. */
    public static function problem(Repository $config, bool $integration): ?string
    {
        $database = $config->get('database.default');

        return match (true) {
            $config->get('queue.default') !== ($integration ? 'redis' : 'sync') => 'la cola no es de prueba',
            $config->get('cache.default') !== ($integration ? 'redis' : 'array') => 'la caché no es de prueba',
            $config->get('session.driver') !== ($integration ? 'redis' : 'array') => 'las sesiones no son de prueba',
            $config->get('session.store') !== null => 'las sesiones usan otro almacén',
            $config->get('queue.failed.database') !== $database,
            $config->get('queue.batching.database') !== $database => 'los trabajos fallidos o por lotes usan otra base',
            $integration => self::integrationProblem($config),
            default => null,
        };
    }

    /** Conserva solo lo comprobado: usar por error otro destino falla en lugar de conectarse. */
    public static function restrict(Repository $config, bool $integration): void
    {
        $queue = $integration ? 'redis' : 'sync';
        $cache = $integration ? 'redis' : 'array';

        $config->set('queue.connections', [$queue => $config->get("queue.connections.{$queue}")]);
        $config->set('cache.stores', [$cache => $config->get("cache.stores.{$cache}")]);

        if (! $integration) {
            $config->set('database.redis', []);
        }
    }

    private static function integrationProblem(Repository $config): ?string
    {
        $redis = $config->get('database.redis');
        $redis = is_array($redis) ? $redis : [];
        $options = is_array($redis['options'] ?? null) ? $redis['options'] : [];
        $prefix = $options['prefix'] ?? null;

        $connections = array_diff_key($redis, ['client' => true, 'options' => true]);
        $queue = $config->get('queue.connections.redis');
        $queue = is_array($queue) ? $queue : [];

        return match (true) {
            ($redis['client'] ?? null) !== 'phpredis' => 'Redis no usa PhpRedis',
            ! self::same($connections, self::redisConnections()) => 'Redis no es el de prueba',
            ! self::same($options, ['cluster' => 'redis', 'persistent' => false, 'prefix' => $prefix]),
            ! is_string($prefix) || preg_match(self::REDIS_PREFIX, $prefix) !== 1 => 'Redis no usa un prefijo de prueba',
            ($queue['driver'] ?? null) !== 'redis',
            ($queue['connection'] ?? null) !== 'default',
            ($queue['queue'] ?? null) !== self::QUEUE => 'la cola no es de prueba',
            ! self::same($config->get('cache.stores.redis'), ['driver' => 'redis', 'connection' => 'cache', 'lock_connection' => 'default']),
            $config->get('cache.prefix') !== self::CACHE_PREFIX => 'la caché no es de prueba',
            $config->get('session.connection') !== 'default' => 'las sesiones no son de prueba',
            default => null,
        };
    }

    /** @return array<string, array<string, string|null>> */
    private static function redisConnections(): array
    {
        return array_map(static fn (string $database): array => [
            'host' => '127.0.0.1',
            'username' => null,
            'password' => self::REDIS_PASSWORD,
            'port' => self::REDIS_PORT,
            'database' => $database,
        ], self::REDIS_DATABASES);
    }

    /**
     * Igualdad exacta sin importar el orden de las claves. Una clave de más, como `url`, también cuenta.
     *
     * @param  array<mixed>  $expected
     */
    private static function same(mixed $actual, array $expected): bool
    {
        if (! is_array($actual) || count($actual) !== count($expected)) {
            return false;
        }

        foreach ($expected as $key => $value) {
            if (! array_key_exists($key, $actual)) {
                return false;
            }

            if (is_array($value) ? ! self::same($actual[$key], $value) : $actual[$key] !== $value) {
                return false;
            }
        }

        return true;
    }
}
