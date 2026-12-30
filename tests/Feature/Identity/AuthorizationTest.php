<?php

declare(strict_types=1);

use App\Http\Errors\ApiException;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\AccessPolicy;
use App\Modules\Identity\Contracts\OrganizationContext;
use App\Modules\Identity\Contracts\Permission;
use App\Modules\Identity\Contracts\ProjectAccess;
use App\Modules\Identity\Contracts\SensitivePermission;
use App\Modules\Identity\CurrentMembership;
use App\Modules\Identity\Http\DenyUndeclaredAccess;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;
use Database\Factories\Identity\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\Browser;

uses(RefreshDatabase::class);

const READ_PERMISSIONS = [
    'catalog:read', 'pr:read', 'pipeline:read', 'deployment:read', 'activity:read', 'health:read', 'alert:read', 'metrics:read',
];

function browserFor(User $user): Browser
{
    $browser = new Browser;
    $browser->login($user->email, UserFactory::PASSWORD)->assertNoContent();

    return $browser;
}

function memberWith(Role $role): Membership
{
    return Membership::factory()->for(User::factory()->withPassword())->role($role)->create()->load('user');
}

function policyFor(Role $role): AccessPolicy
{
    app(CurrentMembership::class)->set('a', $role);
    app(OrganizationContext::class)->enter('a');

    return app(AccessPolicy::class);
}

/** Proyecto "asignado", con permiso para leer sus logs, pero no sus diffs. */
function withAssignedProject(): void
{
    app()->instance(ProjectAccess::class, new class implements ProjectAccess
    {
        public function isAssigned(string $projectId): bool
        {
            return $projectId === 'asignado';
        }

        public function isGranted(SensitivePermission $permission, string $projectId): bool
        {
            return $permission === SensitivePermission::PipelineLogsRead;
        }
    });
}

it('concede a cada rol exactamente sus permisos', function (Role $role, array $permissions): void {
    expect(array_column($role->permissions(), 'value'))->toBe($permissions);
})->with([
    'administrador' => [Role::OrganizationAdmin, [
        ...READ_PERMISSIONS, 'alert:manage', 'integration:manage', 'sync:manage', 'project:manage', 'member:read', 'member:manage', 'audit:read',
    ]],
    'líder técnico' => [Role::TechLead, [...READ_PERMISSIONS, 'alert:manage']],
    'desarrollador' => [Role::Developer, READ_PERMISSIONS],
    'observador' => [Role::Observer, READ_PERMISSIONS],
]);

it('coincide con los roles y permisos del contrato', function (): void {
    /** @var array{components: array{schemas: array<string, array{enum: list<string>}>}} $contract */
    $contract = json_decode((string) file_get_contents(base_path('docs/openapi.yaml')), true);
    $schemas = $contract['components']['schemas'];

    expect(array_column(Role::cases(), 'value'))->toBe($schemas['Role']['enum'])
        ->and(array_column(Permission::cases(), 'value'))->toBe($schemas['Permission']['enum']);
});

it('no incluye los permisos sensibles en ningún rol', function (): void {
    expect(array_column(SensitivePermission::cases(), 'value'))->toBe(['pipeline:logs:read', 'pr:diff:read'])
        ->and(Permission::tryFrom('pipeline:logs:read'))->toBeNull()
        ->and(Permission::tryFrom('pr:diff:read'))->toBeNull();
});

it('asigna el rol con menos permisos si no se indica', function (): void {
    $membership = Membership::factory()->create();
    DB::table('memberships')->insert([
        'id' => str_repeat('0', 26),
        'organization_id' => $membership->organization_id,
        'user_id' => User::factory()->create()->id,
        'status' => 'active',
    ]);

    expect(Membership::query()->findOrFail(str_repeat('0', 26))->role)->toBe(Role::Observer)
        ->and((new Membership)->role)->toBe(Role::Observer);
});

it('aplica el permiso de la ruta según el rol', function (Role $role, int $status): void {
    Route::middleware(['api', ...Access::permission(Permission::MemberRead)])->get('/api/v1/prueba', fn () => []);
    $member = memberWith($role);

    browserFor($member->user)->get('/api/v1/prueba', ['X-Organization-Id' => $member->organization_id])->assertStatus($status);
})->with([
    [Role::OrganizationAdmin, 200], [Role::TechLead, 403], [Role::Developer, 403], [Role::Observer, 403],
]);

/** @param Closure(RoutingRoute): mixed $configure */
it('deniega una ruta que no comprueba su acceso', function (Closure $configure): void {
    $configure(Route::get('/api/v1/prueba', fn () => ['dato' => 'privado']));
    $admin = memberWith(Role::OrganizationAdmin);

    $response = browserFor($admin->user)->get('/api/v1/prueba', ['X-Organization-Id' => $admin->organization_id])
        ->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

    expect($response->getContent())->not->toContain('privado');
})->with([
    'grupo api' => [fn (RoutingRoute $route) => $route->middleware('api')],
    'grupo web' => [fn (RoutingRoute $route) => $route->middleware('web')],
    'fuera de los grupos' => [fn (RoutingRoute $route) => $route],
    'solo con sesión' => [fn (RoutingRoute $route) => $route->middleware(['api', 'auth'])],
    'acceso excluido' => [fn (RoutingRoute $route) => $route->middleware(['api', ...Access::platformAdministrator()])->withoutMiddleware('access:platform')],
    'acceso y sesión excluidos' => [fn (RoutingRoute $route) => $route->middleware(['api', ...Access::platformAdministrator()])->withoutMiddleware(['auth', 'access:platform'])],
]);

/** @param list<string> $excluded */
it('no concede acceso si la ruta excluye la sesión o la organización', function (array $excluded, int $anonymous, int $authenticated): void {
    Route::middleware(['api', ...Access::permission(Permission::CatalogRead)])->withoutMiddleware($excluded)
        ->get('/api/v1/prueba', fn () => ['dato' => 'privado']);

    $member = memberWith(Role::OrganizationAdmin);
    $headers = ['X-Organization-Id' => $member->organization_id];

    foreach ([[new Browser, $anonymous], [browserFor($member->user), $authenticated]] as [$browser, $status]) {
        $response = $browser->get('/api/v1/prueba', $headers)->assertStatus($status);

        expect($response->getContent())->not->toContain('privado')
            ->and($response->json('error.code'))->toBe($status === 401 ? 'UNAUTHENTICATED' : 'FORBIDDEN');
    }
})->with([
    'organización' => [['organization'], 401, 403],
    'sesión y organización' => [['auth', 'organization'], 403, 403],
]);

it('exige la sesión y la membresía aunque la ruta excluya la autenticación', function (): void {
    Route::middleware(['api', ...Access::permission(Permission::CatalogRead)])->withoutMiddleware('auth')->get('/api/v1/prueba', fn () => ['dato' => 'privado']);
    $member = memberWith(Role::Observer);
    $other = memberWith(Role::Observer);
    $headers = ['X-Organization-Id' => $member->organization_id];

    (new Browser)->get('/api/v1/prueba', $headers)->assertUnauthorized();
    browserFor($other->user)->get('/api/v1/prueba', $headers)->assertForbidden()->assertJsonPath('error.code', 'ORGANIZATION_ACCESS_DENIED');
});

it('deniega un permiso sin una organización activa', function (): void {
    app(CurrentMembership::class)->set('a', Role::OrganizationAdmin);

    expect(app(AccessPolicy::class)->allows(Permission::CatalogRead))->toBeFalse();
});

it('no aplica el rol de una organización en otra', function (): void {
    Route::middleware(['api', ...Access::permission(Permission::MemberRead)])->get('/api/v1/prueba', fn () => []);
    $admin = memberWith(Role::OrganizationAdmin);
    $observer = Membership::factory()->for($admin->user)->role(Role::Observer)->create();
    $browser = browserFor($admin->user);

    $browser->get('/api/v1/prueba', ['X-Organization-Id' => $admin->organization_id])->assertOk();
    $browser->get('/api/v1/prueba', ['X-Organization-Id' => $observer->organization_id])->assertForbidden();
});

it('no conserva el rol al trabajar con otra organización en la misma solicitud', function (): void {
    $policy = policyFor(Role::OrganizationAdmin);

    expect($policy->allows(Permission::MemberManage))->toBeTrue()
        ->and(app(OrganizationContext::class)->run('b', fn () => $policy->allows(Permission::CatalogRead)))->toBeFalse();
});

it('aplica un cambio de rol en la siguiente solicitud', function (): void {
    Route::middleware(['api', ...Access::permission(Permission::MemberRead)])->get('/api/v1/prueba', fn () => []);
    $member = memberWith(Role::OrganizationAdmin);
    $browser = browserFor($member->user);
    $headers = ['X-Organization-Id' => $member->organization_id];
    $browser->get('/api/v1/prueba', $headers)->assertOk();

    $member->role = Role::Developer;
    $member->save();

    $browser->get('/api/v1/prueba', $headers)->assertForbidden();
});

it('separa la administración de plataforma de la de una organización', function (): void {
    Route::middleware(['api', ...Access::platformAdministrator()])->get('/api/v1/platform/prueba', fn () => []);
    Route::middleware(['api', ...Access::permission(Permission::CatalogRead)])->get('/api/v1/prueba', fn () => []);
    $member = memberWith(Role::OrganizationAdmin);
    $platform = User::factory()->withPassword()->platformAdministrator()->create();
    $headers = ['X-Organization-Id' => $member->organization_id];

    browserFor($member->user)->get('/api/v1/platform/prueba', $headers)->assertForbidden();
    browserFor($platform)->get('/api/v1/platform/prueba')->assertOk();
    browserFor($platform)->get('/api/v1/prueba', $headers)->assertForbidden()->assertJsonPath('error.code', 'ORGANIZATION_ACCESS_DENIED');
    (new Browser)->get('/api/v1/platform/prueba')->assertUnauthorized();
});

it('comprueba el permiso antes de buscar el registro', function (): void {
    Route::middleware(['api', ...Access::permission(Permission::MemberManage)])
        ->get('/api/v1/prueba/{user}', fn (User $user) => [$user->id]);
    $member = memberWith(Role::Observer);

    browserFor($member->user)->get('/api/v1/prueba/inexistente', ['X-Organization-Id' => $member->organization_id])->assertForbidden();
});

it('deniega los datos de un proyecto que no está asignado', function (?string $project): void {
    withAssignedProject();

    policyFor(Role::OrganizationAdmin)->authorizeInProject(Permission::PipelineRead, $project);
})->with(['ajeno', null])->throws(ApiException::class, 'NOT_FOUND');

it('deniega todos los proyectos mientras no existan asignaciones', function (): void {
    policyFor(Role::OrganizationAdmin)->authorizeInProject(Permission::PipelineRead, 'asignado');
})->throws(ApiException::class, 'NOT_FOUND');

it('exige el permiso del rol antes de evaluar el proyecto', function (): void {
    withAssignedProject();

    policyFor(Role::Observer)->authorizeInProject(Permission::AlertManage, 'ajeno');
})->throws(ApiException::class, 'FORBIDDEN');

it('exige cada permiso sensible por separado', function (): void {
    withAssignedProject();
    $policy = policyFor(Role::OrganizationAdmin);
    $policy->authorizeSensitive(SensitivePermission::PipelineLogsRead, 'asignado');

    expect(fn () => $policy->authorizeSensitive(SensitivePermission::PullRequestDiffRead, 'asignado'))
        ->toThrow(ApiException::class, 'SENSITIVE_PERMISSION_REQUIRED')
        ->and(fn () => $policy->authorizeSensitive(SensitivePermission::PipelineLogsRead, 'ajeno'))
        ->toThrow(ApiException::class, 'NOT_FOUND');
});

it('declara en cada ruta el acceso que indica el contrato', function (): void {
    /** @var array{paths: array<string, array<string, array{x-permission?: string}>>} $contract */
    $contract = json_decode((string) file_get_contents(base_path('docs/openapi.yaml')), true);
    $documented = [];

    foreach ($contract['paths'] as $path => $operations) {
        foreach ($operations as $method => $operation) {
            if (isset($operation['x-permission'])) {
                $uri = (isset($operations['servers']) ? '' : '/api/v1').$path;
                $documented[strtoupper($method).' '.preg_replace('/\{\w+}/', '{}', $uri)] = $operation['x-permission'];
            }
        }
    }

    $names = ['public' => 'público', 'user' => 'usuario autenticado', 'platform' => 'administrador de plataforma'];
    $routes = Route::getRoutes()->getRoutes();
    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        $access = app(DenyUndeclaredAccess::class)->accessOf($route);

        // Laravel añade HEAD a toda ruta GET.
        foreach (array_diff($route->methods(), in_array('GET', $route->methods(), true) ? ['HEAD'] : []) as $method) {
            $key = $method.' /'.preg_replace('/\{\w+}/', '{}', $route->uri());
            expect($documented)->toHaveKey($key)
                ->and($access)->not->toBeNull()
                ->and(explode(',', $documented[$key])[0])->toBe($names[(string) $access] ?? $access);
        }
    }
});
