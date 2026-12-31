<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\ActivationTokens;
use App\Modules\Identity\Actions\ChangeUserStatus;
use App\Modules\Identity\Contracts\AuditActor;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\ConcurrentProcesses;
use Tests\Support\RefreshDatabase;

uses(RefreshDatabase::class);

// Los otros procesos solo ven datos confirmados, y la auditoría no se puede borrar.
beforeEach(fn () => DB::commit());
afterEach(function (): void {
    DB::beginTransaction();
    RefreshDatabaseState::$migrated = false;
});

it('un enlace sirve una sola vez aunque se use varias veces a la vez', function (): void {
    $user = User::factory()->create();
    $token = explode('token=', app(ActivationTokens::class)->issue($user, 5)->url)[1];

    $output = ConcurrentProcesses::run('AccountProbe', array_map(fn (int $number): array => [
        'PROBE_TASK' => 'activate', 'PROBE_USER' => $user->id, 'PROBE_TOKEN' => $token, 'PROBE_PASSWORD' => "frase de prueba ficticia {$number}",
    ], range(1, 4)));

    $matches = array_filter(range(1, 4), fn (int $number): bool => Hash::check("frase de prueba ficticia {$number}", (string) $user->refresh()->password));

    expect([substr_count($output, '[activada]'), substr_count($output, '[rechazada]')])->toBe([1, 3], $output)
        ->and($matches)->toHaveCount(1)
        ->and(DB::table('activation_tokens')->count())->toBe(0)
        ->and(DB::table('audit_entries')->where('action', 'user.activated')->count())->toBe(1);
});

it('cada cambio de estado simultáneo termina las sesiones anteriores', function (): void {
    $user = User::factory()->withPassword()->create();
    $process = fn (string $task): array => ['PROBE_TASK' => $task, 'PROBE_USER' => $user->id];

    $output = ConcurrentProcesses::run('AccountProbe', [$process('toggle'), $process('toggle'), $process('login'), $process('login')]);

    preg_match_all('/\[sesión:(\d+)]/', $output, $sessions);
    $changes = DB::table('audit_entries')->where('action', 'user.status_changed')->count();

    // Cada cambio tiene su propia versión: ninguna se repite ni se pierde.
    expect($changes)->toBeGreaterThanOrEqual(30)
        ->and($user->refresh()->session_version)->toBe($changes)
        ->and($sessions[1])->not->toBeEmpty();

    app(ChangeUserStatus::class)($user->id, Status::Inactive, AuditActor::system());
    app(ChangeUserStatus::class)($user->id, Status::Active, AuditActor::system());

    expect(max(0, ...array_map(intval(...), $sessions[1])))->toBeLessThan($user->refresh()->session_version);
});

it('un cambio a partir de una lectura antigua nunca repite una versión', function (): void {
    $user = User::factory()->withPassword()->create();
    $process = fn (string $task): array => ['PROBE_TASK' => $task, 'PROBE_USER' => $user->id];

    ConcurrentProcesses::run('AccountProbe', [$process('stale'), $process('toggle')]);

    $before = $user->refresh()->session_version;
    // La operación única siempre cambia el estado, así que cada cambio auditado suma al menos uno.
    expect($before)->toBeGreaterThanOrEqual(DB::table('audit_entries')->where('action', 'user.status_changed')->count());

    $stale = User::query()->findOrFail($user->id);
    app(ChangeUserStatus::class)($user->id, $user->status === Status::Active ? Status::Inactive : Status::Active, AuditActor::system());
    $stale->session_version = 0;
    $stale->name = 'Otro nombre';
    $stale->save();

    expect($user->refresh()->session_version)->toBe($before + 1);
});

it('conserva un administrador de plataforma aunque se desactive a todos a la vez', function (): void {
    $users = User::factory()->count(4)->withPassword()->platformAdministrator()->create();

    $output = ConcurrentProcesses::run('AccountProbe', array_values(array_map(fn (User $user): array => ['PROBE_TASK' => 'deactivate', 'PROBE_USER' => $user->id], $users->all())));

    expect([substr_count($output, '[desactivada]'), substr_count($output, '[LAST_PLATFORM_ADMIN]')])->toBe([3, 1], $output)
        ->and(User::query()->where('status', Status::Active)->count())->toBe(1);
});
