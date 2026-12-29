<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

/*
 * Un segundo Redis desechable hace de servidor ajeno, con un trabajo pendiente y una clave en cada base
 * que usan los entornos y las pruebas. Nunca se usa un Redis real.
 */
const FOREIGN_PORT = 16380;
const FOREIGN_DATABASES = [0, 1, 14, 15];

function foreignRedis(): Redis
{
    $redis = new Redis;
    $redis->connect('127.0.0.1', FOREIGN_PORT, 2.0);

    return $redis;
}

function seedForeignRedis(): void
{
    $redis = foreignRedis();
    $redis->flushAll();

    foreach (FOREIGN_DATABASES as $database) {
        $redis->select($database);
        $redis->rPush('sentinel-queues:default', '{"job":"ajeno"}');
        $redis->set('sentinel-sentinel-cache-clave-ajena', 'conservar');
    }
}

/** @return array<int, array{int, mixed, int}> */
function foreignContents(): array
{
    $redis = foreignRedis();
    $contents = [];

    foreach (FOREIGN_DATABASES as $database) {
        $redis->select($database);
        $contents[$database] = [
            (int) $redis->lLen('sentinel-queues:default'),
            $redis->get('sentinel-sentinel-cache-clave-ajena'),
            (int) $redis->dbSize(),
        ];
    }

    return $contents;
}

/**
 * Conexiones recibidas por el servidor ajeno mientras se ejecuta la sonda, sin contar la de esta función.
 *
 * @param  array<string, string>  $environment
 * @return array{Process, int}
 */
function runQueueProbe(array $environment): array
{
    $redis = foreignRedis();
    $connections = static fn (): int => (int) $redis->info('stats')['total_connections_received'];
    $before = $connections();

    $process = new Process(
        [PHP_BINARY, 'vendor/bin/phpunit', 'tests/Support/QueueProbe.php'],
        dirname(__DIR__, 2),
        [...$environment, 'SENTINEL_TEST_DATABASE' => 'mariadb'],
        timeout: 60,
    );
    $process->run();

    return [$process, $connections() - $before];
}

function expectForeignRedisUntouched(): void
{
    expect(foreignContents())->toBe(array_fill_keys(FOREIGN_DATABASES, [1, 'conservar', 2]));
}

beforeEach(fn () => seedForeignRedis());

it('ignora los servicios heredados de la terminal', function (): void {
    [$process, $connections] = runQueueProbe([
        'REDIS_HOST' => '127.0.0.1',
        'REDIS_PORT' => (string) FOREIGN_PORT,
        'REDIS_URL' => 'redis://127.0.0.1:'.FOREIGN_PORT,
        'REDIS_DB' => '0',
        'REDIS_PREFIX' => 'sentinel-',
        'REDIS_QUEUE' => 'default',
        'CACHE_PREFIX' => 'sentinel-cache-',
        'DB_PORT' => '3306',
    ]);

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput())
        ->and($connections)->toBe(0);
    expectForeignRedisUntouched();
});

it('rechaza una configuración en caché con MariaDB de prueba y un Redis ajeno', function (): void {
    $cache = tempnam(sys_get_temp_dir(), 'sentinel-config-');

    foreach (['default' => '0', 'cache' => '1'] as $name => $database) {
        config()->set("database.redis.{$name}", ['host' => '127.0.0.1', 'port' => (string) FOREIGN_PORT, 'database' => $database]);
    }

    config()->set('database.redis.options.prefix', 'sentinel-');
    config()->set('queue.connections.redis.queue', 'default');
    config()->set('cache.prefix', 'sentinel-cache-');
    file_put_contents((string) $cache, '<?php return '.var_export(config()->all(), true).';');

    [$process, $connections] = runQueueProbe(['APP_CONFIG_CACHE' => (string) $cache]);
    unlink((string) $cache);
    fwrite(STDERR, 'CONTROL conexiones='.$connections.' contenido='.json_encode(foreignContents()).PHP_EOL);
    expectForeignRedisUntouched();

    expect($process->getExitCode())->not->toBe(0)
        ->and($process->getOutput().$process->getErrorOutput())->toContain('hay una configuración en caché')
        ->and($connections)->toBe(0);
    expectForeignRedisUntouched();
});
