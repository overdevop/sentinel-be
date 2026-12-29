<?php

declare(strict_types=1);

namespace Tests\Support;

use Redis;
use RedisException;
use RuntimeException;

/**
 * Hace de servidor ajeno en las pruebas de aislamiento: comprueba si reciben conexiones o pierden datos.
 *
 * Se identifica con un usuario que solo existe en compose.testing.yaml. En cualquier otro Redis, también
 * en uno sin contraseña, la autenticación falla antes de enviar otro comando. Solo escribe y borra sus
 * propias claves, distintas en cada ejecución.
 */
final readonly class ForeignRedis
{
    public const int PORT = 16380;

    public const string USERNAME = 'sentinel-testing-foreign';

    public const string PASSWORD = 'sentinel_testing_foreign';

    /** Bases que usan los entornos y las pruebas. */
    private const array DATABASES = [0, 1, 14, 15];

    private function __construct(private Redis $redis, public string $prefix) {}

    /** @throws RuntimeException si el servidor no es el esperado */
    public static function connect(int $port = self::PORT): self
    {
        $redis = new Redis;

        try {
            $redis->connect('127.0.0.1', $port, 2.0);
            $identified = $redis->auth([self::USERNAME, self::PASSWORD]) === true
                && $redis->rawCommand('ACL', 'WHOAMI') === self::USERNAME;
        } catch (RedisException) {
            $identified = false;
        }

        if (! $identified) {
            throw new RuntimeException("El Redis del puerto {$port} no es el de compose.testing.yaml. No se escribió nada en él.");
        }

        return new self($redis, 'ajeno-'.bin2hex(random_bytes(4)).'-');
    }

    public function seed(): void
    {
        foreach (self::DATABASES as $database) {
            $this->redis->select($database);
            $this->redis->rPush($this->prefix.'queues:default', '{"job":"ajeno"}');
            $this->redis->set($this->prefix.'cache-clave-ajena', 'conservar');
        }
    }

    /** Indica si todas las claves sembradas siguen igual y no hay otras con el mismo prefijo. */
    public function isUntouched(): bool
    {
        foreach (self::DATABASES as $database) {
            $this->redis->select($database);
            $keys = $this->redis->keys($this->prefix.'*');
            sort($keys);

            if ($keys !== [$this->prefix.'cache-clave-ajena', $this->prefix.'queues:default']
                || $this->redis->lRange($this->prefix.'queues:default', 0, -1) !== ['{"job":"ajeno"}']
                || $this->redis->get($this->prefix.'cache-clave-ajena') !== 'conservar') {
                return false;
            }
        }

        return true;
    }

    public function clean(): void
    {
        foreach (self::DATABASES as $database) {
            $this->redis->select($database);
            $this->redis->del($this->prefix.'queues:default', $this->prefix.'cache-clave-ajena');
        }
    }

    public function connections(): int
    {
        return (int) $this->redis->info('stats')['total_connections_received'];
    }
}
