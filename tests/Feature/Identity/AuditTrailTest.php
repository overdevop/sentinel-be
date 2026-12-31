<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\AuditAction;
use App\Modules\Identity\Contracts\AuditActor;
use App\Modules\Identity\Contracts\AuditEvent;
use App\Modules\Identity\Contracts\AuditField;
use App\Modules\Identity\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\CrossOrganizationAccess;
use App\Modules\Identity\Contracts\OrganizationContext;
use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Database\Factories\Identity\UserFactory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\Browser;
use Tests\Support\RefreshDatabase;

use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

uses(RefreshDatabase::class);

/** @param  array<string, string>  $metadata */
function auditEvent(?AuditActor $actor = null, ?string $organizationId = null, array $metadata = []): AuditEvent
{
    return new AuditEvent($actor ?? AuditActor::system(), AuditAction::SessionStarted, $organizationId, null, $metadata);
}

function audit(AuditEvent $event): void
{
    app(AuditTrail::class)->record($event);
}

/** @return list<array<string, mixed>> */
function auditEntries(): array
{
    return array_values(DB::table('audit_entries')->orderBy('id')->get()->map(fn (stdClass $row): array => (array) $row)->all());
}

it('guarda los campos requeridos y la hora en UTC', function (): void {
    travelTo('2026-12-30T10:00:00.123456-03:00');
    $user = User::factory()->create();
    $organization = Organization::factory()->create();
    $entity = strtolower((string) Str::ulid());

    audit(new AuditEvent(AuditActor::user($user->id), AuditAction::SessionStarted, $organization->id, $entity, ['previousRole' => 'observer', 'role' => 'developer']));

    [$entry] = auditEntries();
    expect($entry)->toMatchArray([
        'organization_id' => $organization->id,
        'actor_type' => 'user',
        'actor_id' => $user->id,
        'action' => 'session.started',
        'entity_type' => 'user',
        'entity_id' => $entity,
        'occurred_at' => '2026-12-30 13:00:00.123456',
    ])->and(json_decode((string) $entry['metadata'], true))->toBe(['previousRole' => 'observer', 'role' => 'developer']);
});

it('con una organización activa solo registra en ella', function (): void {
    $own = Organization::factory()->create()->id;
    $other = Organization::factory()->create()->id;
    $context = app(OrganizationContext::class);

    $context->run($own, fn () => audit(auditEvent(organizationId: $own)));

    foreach ([$other, null] as $organizationId) {
        expect(fn () => $context->run($own, fn () => audit(auditEvent(organizationId: $organizationId))))->toThrow(CrossOrganizationAccess::class);
    }

    expect(array_column(auditEntries(), 'organization_id'))->toBe([$own]);
});

it('sin una organización activa registra la que indica la acción', function (): void {
    $id = Organization::factory()->create()->id;

    audit(auditEvent(organizationId: $id));

    expect(array_column(auditEntries(), 'organization_id'))->toBe([$id]);
});

it('distingue a una persona de la consola, el sistema y alguien sin identificar', function (): void {
    foreach ([AuditActor::console(), AuditActor::system(), AuditActor::anonymous()] as $actor) {
        audit(auditEvent($actor));
    }

    expect(array_column(auditEntries(), 'actor_type'))->toEqualCanonicalizing(['console', 'system', 'anonymous'])
        ->and(array_filter(array_column(auditEntries(), 'actor_id')))->toBe([]);
});

it('correlaciona la acción con la solicitud', function (): void {
    Route::middleware(Access::public())->get('/api/v1/prueba', fn () => audit(auditEvent()));

    $id = get('/api/v1/prueba')->assertOk()->headers->get('X-Request-Id');

    expect(array_column(auditEntries(), 'correlation_id'))->toBe([$id]);
});

it('no deja un registro de éxito si la operación se revierte', function (): void {
    $operation = function (): void {
        audit(auditEvent());
        throw new RuntimeException;
    };

    expect(fn () => DB::transaction($operation))->toThrow(RuntimeException::class);

    expect(auditEntries())->toBe([]);
});

/** @param Closure(): int $change */
it('no permite modificar ni eliminar un registro', function (Closure $change): void {
    audit(auditEvent());

    $operation = function () use ($change): void {
        $change();
    };

    expect(fn () => DB::transaction($operation))->toThrow(QueryException::class)
        ->and(auditEntries())->toHaveCount(1)
        ->and(auditEntries()[0]['action'])->toBe('session.started');
})->with([
    'modificar' => [fn () => DB::table('audit_entries')->update(['action' => 'otra.accion'])],
    'eliminar' => [fn () => DB::table('audit_entries')->delete()],
]);

it('rechaza metadatos no previstos o que podrían ser un secreto', function (array $metadata): void {
    $message = '';

    try {
        /** @var array<string, string> $metadata */
        auditEvent(metadata: $metadata);
    } catch (InvalidArgumentException $exception) {
        $message = $exception->getMessage();
    }

    expect($message)->not->toBe('')
        ->and($message)->not->toContain((string) reset($metadata));
})->with([
    'contraseña' => [['password' => 'clave-ficticia']],
    'token' => [['token' => 'abc']],
    'token en una clave permitida' => [['role' => 'q7Zx0PfK2sVb9LmN4tRw']],
    'hash en una clave permitida' => [['status' => '$argon2id$v=19$m=65536']],
    'correo' => [['userId' => 'persona@example.com']],
    'texto libre' => [['permission' => 'texto con espacios']],
    // Tienen la forma de un código, pero no están en la lista.
    'palabra en role' => [['role' => 'clavesecreta']],
    'palabra en previousRole' => [['previousRole' => 'clavesecreta']],
    'palabra en status' => [['status' => 'clavesecreta']],
    'palabra en permission' => [['permission' => 'clave:secreta']],
    'palabra en projectId' => [['projectId' => 'clavesecreta']],
    'valor de otra clave' => [['status' => 'developer']],
    'permiso que depende del rol' => [['permission' => 'member:manage']],
    'otras mayúsculas' => [['role' => 'Developer']],
    'espacio al final' => [['role' => 'developer ']],
    'salto de línea al final' => [['role' => "developer\n"]],
    'segundo valor no válido' => [['clavesecreta' => 'clavesecreta', 'role' => 'developer']],
]);

it('acepta solo los valores previstos de cada metadato', function (AuditField $field, array $accepted): void {
    $candidates = ['active', 'inactive', 'organization_admin', 'tech_lead', 'developer', 'observer', 'pr:diff:read', 'pipeline:logs:read', 'clavesecreta', 'member:manage', ''];

    expect(array_values(array_filter($candidates, $field->accepts(...))))->toBe($accepted);
})->with([
    'status' => [AuditField::Status, ['active', 'inactive']],
    'role' => [AuditField::Role, ['organization_admin', 'tech_lead', 'developer', 'observer']],
    'previousRole' => [AuditField::PreviousRole, ['organization_admin', 'tech_lead', 'developer', 'observer']],
    'permission' => [AuditField::Permission, ['pr:diff:read', 'pipeline:logs:read']],
    'projectId' => [AuditField::ProjectId, []],
    'userId' => [AuditField::UserId, []],
]);

it('solo registra acciones y entidades de la lista', function (): void {
    foreach (AuditAction::cases() as $action) {
        audit(new AuditEvent(AuditActor::system(), $action, null, null));
    }

    expect(array_map(fn (array $entry): array => [$entry['action'], $entry['entity_type']], auditEntries()))->toEqualCanonicalizing([
        ['session.started', 'user'],
        ['session.ended', 'user'],
        ['session.login_failed', 'user'],
        ['platform_administrator.created', 'user'],
        ['platform_administrator.recovered', 'user'],
        ['user.created', 'user'],
        ['user.updated', 'user'],
        ['user.activation_issued', 'user'],
        ['user.activated', 'user'],
        ['user.status_changed', 'user'],
    ])->and(AuditAction::tryFrom('clavesecreta'))->toBeNull();
});

it('audita el inicio, el cierre y el fallo de sesión', function (): void {
    $user = User::factory()->withPassword()->create();
    $browser = new Browser;

    $browser->login($user->email, 'clave-incorrecta')->assertUnprocessable();
    $browser->login('nadie@example.com', 'clave-incorrecta')->assertUnprocessable();
    $browser->login($user->email, UserFactory::PASSWORD)->assertNoContent();
    $browser->post('/auth/logout')->assertNoContent();

    $entries = array_map(fn (array $entry): array => [$entry['action'], $entry['actor_type'], $entry['actor_id'], $entry['entity_id']], auditEntries());

    expect($entries)->toEqualCanonicalizing([
        ['session.login_failed', 'anonymous', null, $user->id],
        ['session.login_failed', 'anonymous', null, null],
        ['session.started', 'user', $user->id, $user->id],
        ['session.ended', 'user', $user->id, $user->id],
    ]);
});

it('identifica la cuenta desactivada en un inicio de sesión fallido', function (): void {
    $user = User::factory()->withPassword()->create();
    $user->status = Status::Inactive;
    $user->save();

    (new Browser)->login($user->email, UserFactory::PASSWORD)->assertUnprocessable();

    expect(auditEntries())->toHaveCount(1)->and(auditEntries()[0]['entity_id'])->toBe($user->id);
});

it('no guarda contraseñas, correos ni tokens de sesión', function (): void {
    $user = User::factory()->withPassword()->create(['email' => 'persona@example.com']);
    $browser = new Browser;

    // Alguien escribe su contraseña en el campo del correo.
    $browser->login('mi-clave-ficticia@example.com', 'otra-clave-ficticia')->assertUnprocessable();
    $browser->login($user->email, UserFactory::PASSWORD)->assertNoContent();
    $session = (string) $browser->cookie('sentinel_session');
    $csrf = (string) $browser->cookie('XSRF-TOKEN');
    $browser->post('/auth/logout')->assertNoContent();

    $content = json_encode(auditEntries(), JSON_THROW_ON_ERROR);

    foreach (['clave-ficticia', UserFactory::PASSWORD, 'example.com', $session, $csrf, (string) $user->password] as $secret) {
        expect($content)->not->toContain($secret);
    }
});

/** Hace que la auditoría falle con un error que contiene un dato privado. */
function breakAudit(): void
{
    app()->bind(AuditTrail::class, fn (): AuditTrail => new class implements AuditTrail
    {
        public function record(AuditEvent $event): void
        {
            DB::insert("insert into audit_no_disponible (valor) values ('clave-ficticia')");
        }
    });
}

it('no inicia la sesión si no se puede auditar', function (): void {
    $user = User::factory()->withPassword()->create();
    $browser = new Browser;
    breakAudit();
    Route::middleware(['api', ...Access::user()])->get('/api/v1/prueba', fn () => 'ok');

    $browser->login($user->email, UserFactory::PASSWORD)->assertInternalServerError();
    $browser->get('/api/v1/prueba')->assertUnauthorized();
});

it('cierra la sesión y lo confirma aunque no se pueda auditar', function (): void {
    Route::middleware(['api', ...Access::user()])->get('/api/v1/prueba', fn () => 'ok');
    $user = User::factory()->withPassword()->create();
    $browser = new Browser;
    $browser->login($user->email, UserFactory::PASSWORD)->assertNoContent();
    $browser->get('/api/v1/prueba')->assertOk();
    // Una copia de la cookie, como la tendría otra persona.
    $copy = $browser->withStolenCookies();
    breakAudit();
    $log = Log::spy();

    $browser->post('/auth/logout')->assertNoContent();

    $browser->get('/api/v1/prueba')->assertUnauthorized();
    $copy->get('/api/v1/prueba')->assertUnauthorized();
    expect(array_column(auditEntries(), 'action'))->toBe(['session.started']);
    $log->shouldHaveReceived('critical')->once()->with('No se pudo auditar el cierre de una sesión', ['userId' => $user->id]);
    $log->shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => ! str_contains((string) json_encode([$message, $context]), 'clave-ficticia'));
});
