<?php

declare(strict_types=1);

use App\Modules\Identity\Models\PlatformAdministrator;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

uses(RefreshDatabase::class);

// Los procesos guardan datos fuera de la transacción de la prueba, y la auditoría no se puede borrar.
afterEach(function (): void {
    RefreshDatabaseState::$migrated = false;
});

it('crea un solo administrador aunque el comando se ejecute varias veces a la vez', function (): void {
    $start = microtime(true) + 5;
    $processes = array_map(fn (int $number): Process => new Process(
        [PHP_BINARY, 'vendor/bin/phpunit', 'tests/Support/AdministratorProbe.php'],
        dirname(__DIR__, 2),
        ['SENTINEL_TEST_DATABASE' => 'mariadb', 'PROBE_START' => (string) $start, 'PROBE_NUMBER' => (string) $number, 'PROBE_PREFIX' => config()->string('database.redis.options.prefix')],
        timeout: 60,
    ), range(1, 4));

    array_walk($processes, fn (Process $process) => $process->start());
    $output = implode('', array_map(function (Process $process): string {
        $process->wait();

        return $process->getOutput();
    }, $processes));

    expect([substr_count($output, '[creado]'), substr_count($output, '[rechazado]')])->toBe([1, 3], $output)
        ->and(PlatformAdministrator::query()->count())->toBe(1)
        ->and(User::query()->count())->toBe(1)
        ->and(DB::table('audit_entries')->count())->toBe(1);
});
