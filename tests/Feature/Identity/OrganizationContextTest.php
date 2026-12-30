<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\CrossOrganizationAccess;
use App\Modules\Identity\Contracts\MissingOrganizationContext;
use App\Modules\Identity\Contracts\OrganizationContext;
use App\Modules\Identity\Contracts\Permission;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Database\Factories\Identity\UserFactory;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\Browser;
use Tests\Support\OrganizationNote;
use Tests\Support\OrganizationNoteJob;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Route::middleware(['api', ...Access::permission(Permission::CatalogRead)])->prefix('api/v1/notas')->group(function (): void {
        Route::get('', fn () => OrganizationNote::query()->orderBy('text')->pluck('text'));
        Route::get('{note}', fn (OrganizationNote $note) => ['text' => $note->text]);
    });
    Route::middleware(['api', ...Access::user()])->get('api/v1/sin-organizacion', fn () => OrganizationNote::query()->get());
});

/**
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function inOrganization(Organization|string $organization, Closure $callback): mixed
{
    return app(OrganizationContext::class)->run($organization instanceof Organization ? $organization->id : $organization, $callback);
}

function noteIn(Organization $organization, string $text): OrganizationNote
{
    return inOrganization($organization, fn () => OrganizationNote::query()->create(['text' => $text]));
}

/** La misma nota, leída sin la columna de su organización. */
function withoutOrganization(OrganizationNote $note, Organization $organization): OrganizationNote
{
    return inOrganization($organization, fn () => OrganizationNote::query()->select(['id', 'text', 'position'])->findOrFail($note->id));
}

/** Sesión abierta de un usuario con acceso a las organizaciones A y B. */
final readonly class MemberOfTwo
{
    public function __construct(
        public User $user,
        public Organization $a,
        public Organization $b,
        public Membership $membershipA,
        public Browser $browser,
    ) {}
}

function memberOfTwo(): MemberOfTwo
{
    $user = User::factory()->withPassword()->create();
    [$a, $b] = [Organization::factory()->create(), Organization::factory()->create()];
    $membershipA = Membership::factory()->for($user)->for($a)->create();
    Membership::factory()->for($user)->for($b)->create();
    noteIn($a, 'nota de A');
    noteIn($b, 'nota de B');
    $browser = new Browser;
    $browser->login($user->email, UserFactory::PASSWORD)->assertNoContent();

    return new MemberOfTwo($user, $a, $b, $membershipA, $browser);
}

/** @return array<string, string> */
function organizationHeader(string $id): array
{
    return ['X-Organization-Id' => $id];
}

it('muestra solo los datos de la organización indicada', function (): void {
    $member = memberOfTwo();

    $member->browser->get('/api/v1/notas', organizationHeader($member->a->id))->assertOk()->assertExactJson(['nota de A']);
    $member->browser->get('/api/v1/notas', organizationHeader($member->b->id))->assertOk()->assertExactJson(['nota de B']);
});

it('responde 404 ante un registro de otra organización, igual que si no existe', function (): void {
    $member = memberOfTwo();
    $foreign = noteIn($member->b, 'ajena');
    $own = noteIn($member->a, 'propia');

    foreach ([$foreign->id, strtolower((string) Str::ulid())] as $id) {
        $member->browser->get("/api/v1/notas/{$id}", organizationHeader($member->a->id))
            ->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
    }

    $member->browser->get("/api/v1/notas/{$own->id}", organizationHeader($member->a->id))->assertOk();
});

it('no distingue por qué se niega una organización', function (): void {
    $member = memberOfTwo();
    $inactiveOrganization = Organization::factory()->inactive()->create();
    $inactiveMembership = Organization::factory()->create();
    Membership::factory()->for($member->user)->for($inactiveOrganization)->create();
    Membership::factory()->for($member->user)->for($inactiveMembership)->inactive()->create();

    $responses = array_map(
        fn (string $id): string => (string) preg_replace('/"requestId":"[^"]+"/', '', (string) $member->browser
            ->get('/api/v1/notas', organizationHeader($id))->assertForbidden()->getContent()),
        [
            'inexistente' => strtolower((string) Str::ulid()),
            // Con un miembro activo: solo la persona que consulta es distinta.
            'ajena' => Membership::factory()->create()->organization_id,
            'inactiva' => $inactiveOrganization->id,
            'membresía inactiva' => $inactiveMembership->id,
        ],
    );

    expect(array_unique($responses))->toHaveCount(1)
        ->and(reset($responses))->toContain('ORGANIZATION_ACCESS_DENIED');
});

it('exige una organización con formato válido', function (?string $id): void {
    $member = memberOfTwo();

    $response = $member->browser->get('/api/v1/notas', $id === null ? [] : organizationHeader($id))
        ->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_FAILED');

    expect($response->json('error.details.fields'))->toHaveKey('X-Organization-Id');
})->with([
    'ausente' => [null],
    'vacía' => [''],
    'otro formato' => ['1'],
    'comodín' => ['%'],
    'dos valores' => ['01jexorg000000000000000001, 01jexorg000000000000000002'],
]);

it('responde 401 antes de evaluar la organización', function (): void {
    (new Browser)->get('/api/v1/notas', organizationHeader(Organization::factory()->create()->id))->assertUnauthorized();
});

it('retira el acceso de una sesión abierta al desactivar la membresía', function (): void {
    $member = memberOfTwo();
    $member->membershipA->status = Status::Inactive;
    $member->membershipA->save();

    $member->browser->get('/api/v1/notas', organizationHeader($member->a->id))->assertForbidden();
    $member->browser->get('/api/v1/notas', organizationHeader($member->b->id))->assertOk();
});

it('retira el acceso de una sesión abierta al desactivar la organización', function (): void {
    $member = memberOfTwo();
    $member->a->status = Status::Inactive;
    $member->a->save();

    $member->browser->get('/api/v1/notas', organizationHeader($member->a->id))->assertForbidden();
    $member->browser->get('/api/v1/notas', organizationHeader($member->b->id))->assertOk();
});

it('retira el acceso de una sesión abierta al desactivar el usuario', function (): void {
    $member = memberOfTwo();
    $member->user->status = Status::Inactive;
    $member->user->save();

    foreach ([$member->a, $member->b] as $organization) {
        $member->browser->get('/api/v1/notas', organizationHeader($organization->id))->assertUnauthorized();
    }
});

it('falla sin devolver datos si una ruta olvida la organización', function (): void {
    $member = memberOfTwo();

    $response = $member->browser->get('/api/v1/sin-organizacion', organizationHeader($member->a->id))->assertInternalServerError();

    expect($response->getContent())->not->toContain('nota de');
});

it('impide consultar o escribir sin organización', function (Closure $operation): void {
    noteIn(Organization::factory()->create(), 'existente');

    expect($operation)->toThrow(MissingOrganizationContext::class);
})->with([
    'listar' => [fn () => OrganizationNote::query()->get()],
    'contar' => [fn () => OrganizationNote::query()->count()],
    'crear' => [fn () => OrganizationNote::query()->create(['text' => 'x'])],
    'actualizar' => [fn () => OrganizationNote::query()->update(['text' => 'x'])],
    'eliminar' => [fn () => OrganizationNote::query()->delete()],
]);

it('impide escribir en otra organización', function (Closure $operation): void {
    [$a, $b] = [Organization::factory()->create(), Organization::factory()->create()];
    $note = noteIn($a, 'original');

    expect(fn () => $operation($note, $a, $b))->toThrow(CrossOrganizationAccess::class);

    expect(inOrganization($a, fn () => OrganizationNote::query()->pluck('text')->all()))->toBe(['original'])
        ->and(inOrganization($b, fn () => OrganizationNote::query()->count()))->toBe(0);
})->with([
    'guardar un registro ajeno' => [fn (OrganizationNote $note, Organization $a, Organization $b) => inOrganization($b, fn () => $note->fill(['text' => 'x'])->save())],
    'eliminar un registro ajeno' => [fn (OrganizationNote $note, Organization $a, Organization $b) => inOrganization($b, fn () => $note->delete())],
    'mover un registro propio' => [fn (OrganizationNote $note, Organization $a, Organization $b) => inOrganization($a, fn () => $note->forceFill(['organization_id' => $b->id])->save())],
    'apropiarse de un registro' => [fn (OrganizationNote $note, Organization $a, Organization $b) => inOrganization($b, fn () => $note->forceFill(['organization_id' => $b->id])->save())],
    'guardar sin eventos' => [fn (OrganizationNote $note, Organization $a, Organization $b) => inOrganization($b, fn () => $note->fill(['text' => 'x'])->saveQuietly())],
    'eliminar sin eventos' => [fn (OrganizationNote $note, Organization $a, Organization $b) => inOrganization($b, fn () => $note->deleteQuietly())],
    'incrementar' => [fn (OrganizationNote $note, Organization $a, Organization $b) => inOrganization($b, fn () => $note->increment('position'))],
    'crear en otra sin eventos' => [fn (OrganizationNote $note, Organization $a, Organization $b) => inOrganization($a, fn () => (new OrganizationNote)->forceFill(['id' => strtolower((string) Str::ulid()), 'text' => 'x', 'organization_id' => $b->id])->saveQuietly())],
    'crear en otra si no existe' => [fn (OrganizationNote $note, Organization $a, Organization $b) => inOrganization($a, fn () => (new OrganizationNote)->forceFill(['text' => 'x', 'organization_id' => $b->id])->saveOrIgnore())],
    'guardar sin haber leído la organización' => [fn (OrganizationNote $note, Organization $a, Organization $b) => inOrganization($b, fn () => withoutOrganization($note, $a)->fill(['text' => 'x'])->save())],
    'eliminar sin haber leído la organización' => [fn (OrganizationNote $note, Organization $a, Organization $b) => inOrganization($b, fn () => withoutOrganization($note, $a)->delete())],
    'incrementar sin haber leído la organización' => [fn (OrganizationNote $note, Organization $a, Organization $b) => inOrganization($b, fn () => withoutOrganization($note, $a)->increment('position'))],
    'asignar la organización que no se leyó' => [fn (OrganizationNote $note, Organization $a, Organization $b) => inOrganization($b, fn () => withoutOrganization($note, $a)->forceFill(['organization_id' => $b->id])->save())],
    'crear en otra' => [fn (OrganizationNote $note, Organization $a, Organization $b) => inOrganization($a, fn () => (new OrganizationNote)->forceFill(['text' => 'x', 'organization_id' => $b->id])->save())],
]);

it('no recarga un registro de otra organización ni sin organización', function (): void {
    [$a, $b] = [Organization::factory()->create(), Organization::factory()->create()];
    noteIn($a, 'privada');
    $note = inOrganization($a, fn () => OrganizationNote::query()->select('id')->sole());

    expect(inOrganization($b, fn () => $note->fresh()))->toBeNull()
        ->and(fn () => inOrganization($b, fn () => $note->refresh()))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $note->fresh())->toThrow(MissingOrganizationContext::class)
        ->and(fn () => $note->refresh())->toThrow(MissingOrganizationContext::class)
        ->and($note->getAttributes())->toBe(['id' => $note->id])
        ->and(inOrganization($a, fn () => $note->fresh()?->text))->toBe('privada')
        ->and(inOrganization($a, fn () => $note->refresh()->text))->toBe('privada');
});

it('filtra también las consultas que Laravel crea sin filtros', function (Closure $read): void {
    [$a, $b] = [Organization::factory()->create(), Organization::factory()->create()];
    noteIn($a, 'privada');
    $notes = inOrganization($a, fn () => OrganizationNote::query()->get());
    $count = fn (): int => count($read($notes));

    expect(inOrganization($a, $count))->toBe(1)
        ->and(inOrganization($b, $count))->toBe(0)
        ->and($count)->toThrow(MissingOrganizationContext::class);
})->with([
    'recargar una colección' => [fn (Collection $notes) => $notes->fresh()],
    'consultar desde una colección' => [fn (Collection $notes) => $notes->toQuery()->get()],
    'restaurar por identificador' => [fn (Collection $notes) => (new OrganizationNote)->newQueryForRestoration($notes->modelKeys())->get()],
    'sin filtros globales' => [fn (Collection $notes) => (new OrganizationNote)->newQueryWithoutScopes()->get()],
    'con una alternativa' => [fn (Collection $notes) => (new OrganizationNote)->newModelQuery()->where('text', 'x')->orWhere('text', 'privada')->get()],
]);

it('exige haber leído la organización para escribir, también en la propia', function (): void {
    $a = Organization::factory()->create();
    $note = withoutOrganization(noteIn($a, 'original'), $a);

    expect(fn () => inOrganization($a, fn () => $note->fill(['text' => 'x'])->save()))->toThrow(CrossOrganizationAccess::class);
});

it('no escribe en otra organización aunque el modelo indique una falsa', function (): void {
    [$a, $b] = [Organization::factory()->create(), Organization::factory()->create()];
    $note = noteIn($a, 'original');
    $note->setRawAttributes(['organization_id' => $b->id] + $note->getAttributes(), sync: true);

    inOrganization($b, function () use ($note): void {
        $note->fill(['text' => 'x'])->save();
        $note->delete();
    });

    expect(inOrganization($a, fn () => OrganizationNote::query()->pluck('text')->all()))->toBe(['original']);
});

it('permite escribir en la organización propia', function (): void {
    $a = Organization::factory()->create();
    $note = noteIn($a, 'original');

    inOrganization($a, function () use ($note): void {
        $note->fill(['text' => 'cambiada'])->save();
        $note->increment('position');
        expect(OrganizationNote::query()->first()?->only(['text', 'position']))->toBe(['text' => 'cambiada', 'position' => 1]);
        $note->delete();
        expect(OrganizationNote::query()->count())->toBe(0);
    });
});

it('no permite cambiar la organización durante una solicitud', function (): void {
    $context = app(OrganizationContext::class);
    $context->enter('a');

    expect(fn () => $context->enter('b'))->toThrow(LogicException::class)->and($context->id())->toBe('a');
});

it('restaura el contexto anterior, también si hay un error', function (): void {
    $context = app(OrganizationContext::class);

    expect(fn () => $context->run('a', fn () => throw new RuntimeException('previsto')))->toThrow(RuntimeException::class, 'previsto')
        ->and(fn () => $context->id())->toThrow(MissingOrganizationContext::class)
        ->and($context->run('a', fn () => [$context->run('b', $context->id(...)), $context->id()]))->toBe(['b', 'a']);
});

it('impide enviar un modelo a la cola', function (): void {
    noteIn(Organization::factory()->create(), 'x')->getQueueableId();
})->throws(LogicException::class);

it('conserva el contexto de la solicitud tras ejecutar un job de otra organización', function (): void {
    [$a, $b] = [Organization::factory()->create(), Organization::factory()->create()];

    inOrganization($a, function () use ($a, $b): void {
        app(Dispatcher::class)->dispatchNow(new OrganizationNoteJob($b->id, 'job'));

        expect(app(OrganizationContext::class)->id())->toBe($a->id)->and(OrganizationNote::query()->count())->toBe(0);
    });

    expect(inOrganization($b, fn () => OrganizationNote::query()->pluck('text')->all()))->toBe(['job:0']);
});
