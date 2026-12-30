<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\AccessPolicy;
use App\Modules\Identity\Contracts\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\IsolationProbe;
use Tests\Support\OrganizationNote;

uses(RefreshDatabase::class);

/** El proyecto de cada nota ficticia se guarda en su texto. */
function noteOfProject(string $organizationId, string $projectId): OrganizationNote
{
    return OrganizationNote::query()->create(['text' => $projectId.'/'.Str::random(12)]);
}

/** @return list<string> */
function problemsOf(string $method, string $uri, Permission $permission = Permission::MemberManage, bool $perProject = false): array
{
    return IsolationProbe::problems($method, "/api/v1/{$uri}", $permission, noteOfProject(...), $method === 'GET' ? [] : ['text' => 'texto nuevo'], $perProject);
}

/** @param list<string>|null $access */
function noteRoute(string $method, string $uri, Closure $action, ?array $access = null): void
{
    Route::middleware(['api', ...($access ?? Access::permission(Permission::MemberManage))])->match([$method], "/api/v1/{$uri}", $action);
}

it('no encuentra problemas en un endpoint aislado', function (string $method, string $uri, Closure $action): void {
    noteRoute($method, $uri, $action);

    expect(problemsOf($method, $uri))->toBe([]);
})->with([
    'lista' => ['GET', 'notas', fn () => OrganizationNote::query()->get(['id', 'text'])],
    'detalle' => ['GET', 'notas/{id}', fn (string $id) => OrganizationNote::query()->findOrFail($id)],
    'crear' => ['POST', 'notas', fn (Request $request) => OrganizationNote::query()->create(['text' => $request->input('text')])],
    'modificar' => ['PATCH', 'notas/{id}', fn (Request $request, string $id) => OrganizationNote::query()->findOrFail($id)->update(['text' => $request->input('text')])],
    'eliminar' => ['DELETE', 'notas/{id}', fn (string $id) => OrganizationNote::query()->findOrFail($id)->delete()],
]);

it('no confunde con una fuga un valor común a ambos registros', function (): void {
    $create = fn (): OrganizationNote => OrganizationNote::query()->create(['text' => 'texto compartido']);
    $probe = fn (string $uri): array => IsolationProbe::problems('GET', "/api/v1/{$uri}", Permission::MemberManage, $create);
    noteRoute('GET', 'notas', fn () => OrganizationNote::query()->get(['id', 'text']));
    noteRoute('GET', 'todas', fn () => DB::table('organization_notes')->get(['id', 'text']));

    expect($probe('notas'))->toBe([])
        ->and($probe('todas'))->toContain('muestra datos de otra organización');
});

it('admite una creación con valores únicos', function (): void {
    noteRoute('POST', 'notas', function (Request $request): OrganizationNote {
        abort_if(OrganizationNote::query()->where('text', $request->input('text'))->exists(), 422);

        return OrganizationNote::query()->create(['text' => $request->input('text')]);
    });
    $probe = fn (array|Closure $body): array => IsolationProbe::problems('POST', '/api/v1/notas', Permission::MemberManage, noteOfProject(...), $body);

    expect($probe(fn (): array => ['text' => Str::random(12)]))->toBe([])
        ->and($probe(['text' => 'siempre igual']))->toBe(['el acceso legítimo responde 422']);
});

it('detecta un endpoint sin aislamiento', function (string $method, string $uri, Closure $action, string $problem): void {
    noteRoute($method, $uri, $action);

    expect(problemsOf($method, $uri))->toContain($problem);
})->with([
    'lista de todas las organizaciones' => ['GET', 'notas', fn () => DB::table('organization_notes')->get(), 'muestra datos de otra organización'],
    'detalle sin filtro' => ['GET', 'notas/{id}', fn (string $id) => (array) DB::table('organization_notes')->find($id), 'muestra datos de otra organización'],
    'organización indicada en la solicitud' => ['GET', 'notas', fn (Request $request) => $request->has('organizationId')
        ? DB::table('organization_notes')->where('organization_id', $request->input('organizationId'))->get()
        : OrganizationNote::query()->get(), 'muestra datos de otra organización'],
    'creación en otra organización' => ['POST', 'notas', fn (Request $request) => ['ok' => DB::table('organization_notes')->insert([
        'id' => strtolower((string) Str::ulid()), 'text' => 'texto', 'organization_id' => $request->input('organization_id', $request->header('X-Organization-Id')),
    ])], 'un acceso a otra organización modifica datos'],
    'modificación sin filtro, aunque responda 404' => ['PATCH', 'notas/{id}', function (string $id): array {
        DB::table('organization_notes')->where('id', $id)->update(['text' => 'cambiado']);

        return ['text' => OrganizationNote::query()->findOrFail($id)->text];
    }, 'un acceso a otra organización modifica datos'],
    'modificación de la organización propia antes de responder 404' => ['PATCH', 'notas/{id}', function (Request $request, string $id): array {
        DB::table('organization_notes')->where('organization_id', $request->header('X-Organization-Id'))->update(['text' => 'cambiado '.Str::random(6)]);

        return ['text' => OrganizationNote::query()->findOrFail($id)->text];
    }, 'un acceso a otra organización modifica datos'],
    'eliminación en la organización propia con un registro inexistente' => ['DELETE', 'notas/{id}', function (Request $request, string $id): array {
        if (DB::table('organization_notes')->where('id', $id)->doesntExist()) {
            DB::table('organization_notes')->where('organization_id', $request->header('X-Organization-Id'))->delete();
        }

        return ['ok' => OrganizationNote::query()->findOrFail($id)->delete()];
    }, 'un acceso a otra organización modifica datos'],
    'lectura que modifica datos' => ['GET', 'notas', function (Request $request): mixed {
        DB::table('organization_notes')->where('organization_id', $request->header('X-Organization-Id'))->increment('position');

        return OrganizationNote::query()->get();
    }, 'un acceso a otra organización modifica datos'],
    'creación rechazada que guarda la fila' => ['POST', 'notas', function (Request $request): OrganizationNote {
        $note = OrganizationNote::query()->create(['text' => 'texto nuevo']);
        abort_if($request->has('organizationId'), 422);

        return $note;
    }, 'un acceso a otra organización modifica datos'],
    'modificación legítima que alcanza a otras organizaciones' => ['PATCH', 'notas/{id}', function (string $id): array {
        $note = OrganizationNote::query()->findOrFail($id);
        DB::table('organization_notes')->update(['text' => 'cambiado']);

        return ['text' => $note->text];
    }, 'el acceso legítimo modifica datos de otra organización'],
    'respuesta que revela si existe' => ['GET', 'notas/{id}', function (string $id): array {
        abort_if(DB::table('organization_notes')->where('id', $id)->exists() && OrganizationNote::query()->find($id) === null, 403);

        return ['text' => OrganizationNote::query()->findOrFail($id)->text];
    }, 'distingue un registro de otra organización de uno inexistente'],
    'membresía en vez de organización activa' => ['GET', 'notas/{id}', fn (Request $request, string $id) => (array) (DB::table('organization_notes')->where('id', $id)
        ->whereIn('organization_id', DB::table('memberships')->where('user_id', $request->user()?->getAuthIdentifier())->pluck('organization_id'))->first() ?? abort(404)),
        'muestra datos de otra organización propia'],
    'endpoint que siempre falla' => ['GET', 'notas/{id}', fn () => abort(404), 'el acceso legítimo responde 404'],
    'lista vacía' => ['GET', 'notas', fn () => [], 'la lista no incluye el registro propio'],
]);

it('detecta un acceso mal declarado', function (Closure $access, string $problem): void {
    noteRoute('GET', 'notas', fn () => DB::table('organization_notes')->get(), $access());

    expect(problemsOf('GET', 'notas'))->toContain($problem);
})->with([
    'público' => [fn () => Access::public(), 'sin sesión responde 200 y no 401 UNAUTHENTICATED'],
    'cualquier usuario' => [fn () => Access::user(), 'con el encabezado de otra organización responde 200 y no 403 ORGANIZATION_ACCESS_DENIED'],
    'otro permiso' => [fn () => Access::permission(Permission::CatalogRead), 'con el rol observer responde 200 y no 403 FORBIDDEN'],
]);

it('comprueba también el acceso entre proyectos', function (): void {
    $project = fn (OrganizationNote $note): string => Str::before($note->text, '/');
    noteRoute('GET', 'aislado/{id}', function (string $id, AccessPolicy $policy) use ($project): array {
        $note = OrganizationNote::query()->find($id);
        $policy->authorizeInProject(Permission::MemberManage, $note === null ? null : $project($note));

        return ['text' => $note?->text];
    });
    noteRoute('GET', 'sin-proyecto/{id}', fn (string $id) => OrganizationNote::query()->findOrFail($id));

    expect(problemsOf('GET', 'aislado/{id}', perProject: true))->toBe([])
        ->and(problemsOf('GET', 'sin-proyecto/{id}', perProject: true))->toContain('muestra datos de un proyecto sin asignar')
        ->and(problemsOf('GET', 'sin-proyecto/{id}'))->toBe([]);
});

it('comprueba que no se pueda crear ni listar en un proyecto sin asignar', function (string $method, string $uri, array $body): void {
    $run = function (Request $request, bool $checked): mixed {
        $project = $request->route('project') ?? $request->input('projectId');
        $project = is_string($project) ? $project : '';

        if ($checked) {
            app(AccessPolicy::class)->authorizeInProject(Permission::MemberManage, $project);
        }

        return $request->isMethod('GET')
            ? OrganizationNote::query()->where('text', 'like', $project.'/%')->get()
            : OrganizationNote::query()->create(['text' => $project.'/nota nueva']);
    };
    noteRoute($method, "aislado/{$uri}", fn (Request $request) => $run($request, true));
    noteRoute($method, "sin-comprobar/{$uri}", fn (Request $request) => $run($request, false));
    /** @var array<string, string> $body */
    $probe = fn (string $prefix): array => IsolationProbe::problems($method, "/api/v1/{$prefix}/{$uri}", Permission::MemberManage, noteOfProject(...), $body, perProject: true);

    expect($probe('aislado'))->toBe([])
        ->and($probe('sin-comprobar'))->toContain($method === 'GET' ? 'muestra datos de un proyecto sin asignar' : 'un acceso a un proyecto sin asignar modifica datos');
})->with([
    'crear, con el proyecto en la dirección' => ['POST', '{project}/notas', []],
    'crear, con el proyecto en el cuerpo' => ['POST', 'notas', ['projectId' => '{project}']],
    'listar' => ['GET', '{project}/notas', []],
]);

it('comprueba que el acceso a un proyecto asignado no alcance a los demás', function (string $method, Closure $action, string $problem): void {
    noteRoute($method, '{project}/notas/{id}', function (Request $request, string $project, string $id) use ($action): mixed {
        app(AccessPolicy::class)->authorizeInProject(Permission::MemberManage, $project);
        $note = OrganizationNote::query()->where('text', 'like', $project.'/%')->findOrFail($id);

        return $action($request, $note);
    });

    expect(problemsOf($method, '{project}/notas/{id}', perProject: true))->toBe([$problem]);
})->with([
    'lectura' => ['GET', fn (Request $request, OrganizationNote $note) => OrganizationNote::query()->get(), 'el acceso legítimo muestra datos de un proyecto sin asignar'],
    'modificación' => ['PATCH', function (Request $request, OrganizationNote $note): array {
        OrganizationNote::query()->update(['text' => 'cambiado']);

        return ['ok' => true];
    }, 'el acceso legítimo modifica datos de un proyecto sin asignar'],
    'lectura de otra organización' => ['GET', fn (Request $request, OrganizationNote $note) => DB::table('organization_notes')
        ->where('organization_id', '<>', $note->organization_id)->get(), 'el acceso legítimo muestra datos de otra organización'],
]);

it('exige indicar el proyecto al comprobar una creación', function (): void {
    problemsOf('POST', 'notas', perProject: true);
})->throws(LogicException::class, '{project}');
