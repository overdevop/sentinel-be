<?php

declare(strict_types=1);

use App\Modules\Identity\Models\PlatformAdministrator;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\Support\ConcurrentProcesses;
use Tests\Support\RefreshDatabase;

uses(RefreshDatabase::class);

// Los procesos guardan datos fuera de la transacción de la prueba, y la auditoría no se puede borrar.
afterEach(function (): void {
    RefreshDatabaseState::$migrated = false;
});

it('crea un solo administrador aunque el comando se ejecute varias veces a la vez', function (): void {
    $output = ConcurrentProcesses::run('AdministratorProbe', array_map(fn (int $number): array => ['PROBE_NUMBER' => (string) $number], range(1, 4)));

    expect([substr_count($output, '[creado]'), substr_count($output, '[rechazado]')])->toBe([1, 3], $output)
        ->and(PlatformAdministrator::query()->count())->toBe(1)
        ->and(User::query()->count())->toBe(1)
        ->and(DB::table('audit_entries')->count())->toBe(1);
});
