<?php

declare(strict_types=1);

namespace Tests\Support;

use Symfony\Component\Process\Process;

/** Ejecuta una prueba auxiliar en varios procesos que empiezan a la vez, como lo harían varias solicitudes. */
final class ConcurrentProcesses
{
    /**
     * @param  list<array<string, string>>  $processes  Variables de entorno de cada proceso
     * @return string lo que escriben todos
     */
    public static function run(string $probe, array $processes): string
    {
        $start = (string) (microtime(true) + 5);
        $running = array_map(fn (array $environment): Process => new Process(
            [PHP_BINARY, 'vendor/bin/phpunit', "tests/Support/{$probe}.php"],
            dirname(__DIR__, 2),
            ['SENTINEL_TEST_DATABASE' => 'mariadb', 'PROBE_START' => $start, 'PROBE_PREFIX' => config()->string('database.redis.options.prefix'), ...$environment],
            timeout: 60,
        ), $processes);

        array_walk($running, fn (Process $process) => $process->start());

        return implode('', array_map(function (Process $process): string {
            // Un proceso que falla no demuestra nada sobre los demás.
            if ($process->wait() !== 0) {
                throw new \RuntimeException("Un proceso falló:\n".$process->getOutput().$process->getErrorOutput());
            }

            return $process->getOutput();
        }, $running));
    }

    /** Lo llama cada proceso cuando está listo. */
    public static function waitForStart(): void
    {
        $start = (float) getenv('PROBE_START');

        if (microtime(true) >= $start) {
            throw new \RuntimeException('El proceso arrancó tarde y no coincidió con los demás.');
        }

        time_sleep_until($start);
    }
}
