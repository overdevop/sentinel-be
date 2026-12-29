<?php

declare(strict_types=1);

use Illuminate\Redis\Connectors\PhpRedisConnector;
use Illuminate\Support\Facades\Redis as RedisFacade;
use Symfony\Component\Process\Process;
use Tests\Support\ForeignRedis;
use Tests\Support\TestServicesGuard;

/** Redis desechable sin contraseña. Compose le añade la clave "centinela"; las pruebas solo la leen. */
const OPEN_REDIS_PORT = 16381;

/** @param  Closure(ForeignRedis): void  $test */
function withForeignRedis(Closure $test): void
{
    $foreign = ForeignRedis::connect();
    $foreign->seed();

    try {
        $test($foreign);
    } finally {
        $foreign->clean();
    }
}

/**
 * Ejecuta la sonda en otro proceso y cuenta las conexiones que recibe el servidor ajeno.
 *
 * @param  array<string, string>  $environment
 * @return array{Process, int}
 */
function runQueueProbe(ForeignRedis $foreign, array $environment): array
{
    $before = $foreign->connections();

    $process = new Process(
        [PHP_BINARY, 'vendor/bin/phpunit', 'tests/Support/QueueProbe.php'],
        dirname(__DIR__, 2),
        [...$environment, 'SENTINEL_TEST_DATABASE' => 'mariadb'],
        timeout: 60,
    );
    $process->run();

    return [$process, $foreign->connections() - $before];
}

function openRedis(): Redis
{
    $redis = new Redis;
    $redis->connect('127.0.0.1', OPEN_REDIS_PORT, 2.0);

    return $redis;
}

/**
 * Llamadas aceptadas por comando, sin contar las que usa esta comprobación.
 *
 * @return array<string, int>
 */
function acceptedCommands(Redis $redis): array
{
    $accepted = [];

    foreach ($redis->info('commandstats') as $name => $stats) {
        preg_match('/calls=(\d+).*rejected_calls=(\d+),failed_calls=(\d+)/', is_string($stats) ? $stats : '', $match);
        $accepted[$name] = (int) ($match[1] ?? 0) - (int) ($match[3] ?? 0);
    }

    return array_filter(array_diff_key($accepted, ['cmdstat_info' => 0, 'cmdstat_get' => 0]));
}

it('ignora los servicios heredados de la terminal', function (): void {
    withForeignRedis(function (ForeignRedis $foreign): void {
        [$process, $connections] = runQueueProbe($foreign, [
            'REDIS_HOST' => '127.0.0.1',
            'REDIS_PORT' => (string) ForeignRedis::PORT,
            'REDIS_USERNAME' => ForeignRedis::USERNAME,
            'REDIS_PASSWORD' => ForeignRedis::PASSWORD,
            'REDIS_DB' => '0',
            'REDIS_PREFIX' => $foreign->prefix,
            'REDIS_QUEUE' => 'default',
            'CACHE_PREFIX' => 'cache-',
            'DB_PORT' => '3306',
        ]);

        expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput())
            ->and($connections)->toBe(0)
            ->and($foreign->isUntouched())->toBeTrue();
    });
});

it('rechaza una configuración en caché con MariaDB de prueba y un Redis ajeno', function (): void {
    withForeignRedis(function (ForeignRedis $foreign): void {
        $cache = (string) tempnam(sys_get_temp_dir(), 'sentinel-config-');

        foreach (['default' => '0', 'cache' => '1'] as $name => $database) {
            config()->set("database.redis.{$name}", [
                'host' => '127.0.0.1',
                'port' => (string) ForeignRedis::PORT,
                'username' => ForeignRedis::USERNAME,
                'password' => ForeignRedis::PASSWORD,
                'database' => $database,
            ]);
        }

        config()->set('database.redis.options.prefix', $foreign->prefix);
        config()->set('queue.connections.redis.queue', 'default');
        config()->set('cache.prefix', 'cache-');
        file_put_contents($cache, '<?php return '.var_export(config()->all(), true).';');

        [$process, $connections] = runQueueProbe($foreign, ['APP_CONFIG_CACHE' => $cache]);
        unlink($cache);

        expect($process->getExitCode())->not->toBe(0)
            ->and($process->getOutput().$process->getErrorOutput())->toContain('hay una configuración en caché')
            ->and($connections)->toBe(0)
            ->and($foreign->isUntouched())->toBeTrue();
    });
});

it('no escribe en un Redis inesperado sin contraseña', function (string $client): void {
    $open = openRedis();
    expect($open->get('centinela'))->toBe('conservar');
    $before = acceptedCommands($open);

    expect(fn () => match ($client) {
        'servidor ajeno' => ForeignRedis::connect(OPEN_REDIS_PORT),
        default => (new PhpRedisConnector)->connect(
            [...config()->array('database.redis.default'), 'port' => (string) OPEN_REDIS_PORT],
            config()->array('database.redis.options'),
        )->ping(),
    })->toThrow(Exception::class);

    // Ningún otro comando llegó a ejecutarse, tampoco los de borrado.
    expect(acceptedCommands($open))->toBe($before)
        ->and($open->get('centinela'))->toBe('conservar');
})->with(['servidor ajeno', 'aplicación de prueba']);

it('no escribe en un Redis inesperado con otras credenciales', function (): void {
    RedisFacade::set('centinela', 'conservar');

    expect(fn () => ForeignRedis::connect((int) TestServicesGuard::REDIS_PORT))->toThrow(RuntimeException::class, 'No se escribió nada')
        ->and(RedisFacade::get('centinela'))->toBe('conservar');

    RedisFacade::del('centinela');
});
