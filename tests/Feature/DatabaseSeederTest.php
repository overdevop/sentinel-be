<?php

declare(strict_types=1);

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Models\PlatformAdministrator;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\Browser;

uses(RefreshDatabase::class);

/** Ejecuta el seeder y devuelve la contraseña que muestra. */
function seedDemo(): string
{
    expect(Artisan::call('db:seed', ['--force' => true]))->toBe(0);
    preg_match('/ejecución: (\w+)/', Artisan::output(), $match);

    return $match[1] ?? '';
}

/** Identificador reservado de la cuenta "ambas". */
const DEMO_USER_ID = '01jexvsrdem000000000000009';

/** @return array<string, string> contenido de cada tabla */
function databaseContent(): array
{
    $content = [];

    foreach (['organizations', 'users', 'memberships', 'platform_administrators'] as $table) {
        $content[$table] = DB::table($table)->orderBy($table === 'platform_administrators' ? 'user_id' : 'id')->get()->toJson();
    }

    return $content;
}

it('usa identificadores reservados válidos', function (): void {
    seedDemo();

    expect(User::query()->where('email', 'ambas@example.com')->sole()->id)->toBe(DEMO_USER_ID)
        ->and([...User::query()->pluck('id'), ...Organization::query()->pluck('id')])->each->toMatch('/^[0-7][0-9a-hjkmnp-tv-z]{25}$/');
});

it('crea dos organizaciones con todos los roles y los casos inactivos', function (): void {
    seedDemo();

    $organizations = Organization::query()->with('memberships')->get();
    expect($organizations)->toHaveCount(2);

    foreach ($organizations as $organization) {
        expect($organization->memberships->pluck('role')->unique()->all())->toEqualCanonicalizing(Role::cases());
    }

    expect(User::query()->where('email', 'ambas@example.com')->sole()->memberships()->count())->toBe(2)
        ->and(User::query()->where('status', Status::Inactive)->count())->toBe(1)
        ->and(Membership::query()->where('status', Status::Inactive)->count())->toBe(1)
        // Si existiera uno, no se podría inicializar el primero.
        ->and(PlatformAdministrator::query()->count())->toBe(0);
});

it('se puede repetir sin duplicar y restaura el estado inicial', function (): void {
    $user = User::factory()->create(['email' => 'propia@example.org', 'name' => 'Cuenta propia']);
    seedDemo();
    $count = fn (): array => array_map(fn (string $table): int => DB::table($table)->count(), ['organizations', 'users', 'memberships']);
    $before = $count();
    $membership = Membership::query()->where('role', Role::TechLead)->firstOrFail();
    $membership->role = Role::OrganizationAdmin;
    $membership->status = Status::Inactive;
    $membership->save();

    seedDemo();

    expect($count())->toBe($before)
        ->and($membership->refresh()->role)->toBe(Role::TechLead)
        ->and($membership->status)->toBe(Status::Active)
        ->and($user->refresh()->name)->toBe('Cuenta propia');
});

it('no cambia nada si un dato ajeno coincide con uno ficticio', function (Closure $create): void {
    $create();
    $before = databaseContent();

    expect(fn () => Artisan::call('db:seed', ['--force' => true]))->toThrow(RuntimeException::class, 'No se cambió nada')
        ->and(Artisan::output())->not->toContain('ejecución:')
        ->and(databaseContent())->toBe($before);
})->with([
    'cuenta con el mismo correo' => [fn () => User::factory()->withPassword()->create(['email' => 'ambas@example.com'])],
    'cuenta inactiva con el mismo correo' => [fn () => User::factory()->inactive()->create(['email' => 'usuario.inactivo@example.com'])],
    'administrador de plataforma con el mismo correo' => [fn () => User::factory()->withPassword()->platformAdministrator()->create(['email' => 'ambas@example.com'])],
    'cuenta con el mismo identificador' => [fn () => User::factory()->create(['id' => DEMO_USER_ID])],
    'cuentas distintas con el correo y el identificador' => [function (): void {
        User::factory()->create(['id' => DEMO_USER_ID]);
        User::factory()->create(['email' => 'ambas@example.com']);
    }],
    'organización con el mismo identificador' => [fn () => Organization::factory()->create(['id' => '01jex0rg00000000000000000b', 'name' => 'Otra organización'])],
]);

it('no restaura una cuenta ficticia que administra la plataforma', function (): void {
    seedDemo();
    $user = User::query()->findOrFail(DEMO_USER_ID);
    (new PlatformAdministrator)->user()->associate($user)->save();
    $before = databaseContent();

    expect(fn () => Artisan::call('db:seed', ['--force' => true]))->toThrow(RuntimeException::class, 'ambas@example.com')
        ->and(databaseContent())->toBe($before);
});

it('no toca las cuentas ni las membresías ajenas', function (): void {
    seedDemo();
    $own = Membership::factory()->create(['organization_id' => '01jex0rg00000000000000000a', 'role' => Role::TechLead]);
    $administrator = User::factory()->withPassword()->platformAdministrator()->create();
    $rows = fn (): array => [
        DB::table('users')->whereIn('id', [$own->user_id, $administrator->id])->orderBy('id')->get()->all(),
        DB::table('memberships')->where('id', $own->id)->get()->all(),
        DB::table('platform_administrators')->get()->all(),
    ];
    $before = $rows();

    seedDemo();

    expect($rows())->toEqual($before);
});

it('genera una contraseña distinta en cada ejecución', function (): void {
    $first = seedDemo();
    $second = seedDemo();

    expect(strlen($second))->toBe(20)->and($second)->not->toBe($first);
    (new Browser)->login('ambas@example.com', $second)->assertNoContent();
    (new Browser)->login('ambas@example.com', $first)->assertUnprocessable();
    (new Browser)->login('usuario.inactivo@example.com', $second)->assertUnprocessable();
});

it('no se ejecuta fuera de un entorno local, tampoco con --force', function (string $environment): void {
    app()->detectEnvironment(fn (): string => $environment);

    expect(fn () => Artisan::call('db:seed', ['--force' => true]))->toThrow(RuntimeException::class)
        ->and(User::query()->count())->toBe(0);
})->with(['production', 'staging', 'otro']);

it('usa solo datos ficticios', function (): void {
    seedDemo();

    expect(User::query()->pluck('email')->reject(fn (string $email): bool => str_ends_with($email, '@example.com'))->all())->toBe([])
        ->and(User::query()->pluck('name')->reject(fn (string $name): bool => str_starts_with($name, 'Demo '))->all())->toBe([])
        ->and(Organization::query()->pluck('name')->reject(fn (string $name): bool => str_contains($name, 'Demo'))->all())->toBe([]);
});
