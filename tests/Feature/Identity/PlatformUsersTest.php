<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\RecoverPlatformAdministrator;
use App\Modules\Identity\Contracts\AuditAction;
use App\Modules\Identity\Contracts\AuditEvent;
use App\Modules\Identity\Contracts\AuditTrail;
use App\Modules\Identity\DatabaseAuditTrail;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Database\Factories\Identity\UserFactory;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Browser;
use Tests\Support\RefreshDatabase;

uses(RefreshDatabase::class);

const USERS = '/api/v1/platform/users';

function signedInAs(User $user): Browser
{
    $browser = new Browser;
    $browser->login($user->email, UserFactory::PASSWORD)->assertNoContent();

    return $browser;
}

function platformAdministrator(): User
{
    return User::factory()->withPassword()->platformAdministrator()->create();
}

/**
 * @param  array<string, mixed>  $data
 * @return TestResponse<Response>
 */
function patchUser(Browser $browser, User $user, array $data): TestResponse
{
    return $browser->request('PATCH', USERS.'/'.$user->id, $data);
}

/** @return list<array{string, string|null, string|null, string}> acción, actor, entidad y metadatos, sin los inicios de sesión */
function auditedChanges(): array
{
    return array_values(DB::table('audit_entries')->where('action', 'not like', 'session.%')->orderBy('occurred_at')->orderBy('id')->get()
        ->map(fn (stdClass $entry): array => [$entry->action, $entry->actor_id, $entry->entity_id, $entry->metadata])->all());
}

/**
 * @param  TestResponse<Response>  $response
 * @return list<mixed>
 */
function listedIds(TestResponse $response): array
{
    return array_column((array) $response->assertOk()->json('data'), 'id');
}

/** @param list<string> $texts */
function expectWithout(string $content, array $texts): void
{
    expect(array_values(array_filter($texts, fn (string $text): bool => str_contains($content, $text))))->toBe([]);
}

it('crea una cuenta y entrega su enlace una sola vez', function (): void {
    $admin = platformAdministrator();
    $browser = signedInAs($admin);

    $response = $browser->post(USERS, ['name' => '  Persona Demo ', 'email' => ' Persona@Example.com '])->assertCreated();
    $user = User::query()->where('email', 'persona@example.com')->sole();

    expect($response->json('data.user'))->toBe([
        'id' => $user->id, 'name' => 'Persona Demo', 'email' => 'persona@example.com', 'status' => 'active', 'isPlatformAdmin' => false,
        'activatedAt' => null, 'createdAt' => $response->json('data.user.createdAt'),
    ])->and(auditedChanges())->toEqualCanonicalizing([
        ['user.created', $admin->id, $user->id, '{}'],
        ['user.activation_issued', $admin->id, $user->id, '{}'],
    ]);

    $token = Str::after((string) $response->json('data.activation.url'), '#token=');
    expect($token)->toMatch('/^[\w-]{43}$/')
        ->and($browser->get(USERS.'/'.$user->id)->getContent())->not->toContain($token)
        ->and($browser->get(USERS)->getContent())->not->toContain($token);
    expectWithout((string) json_encode(DB::table('audit_entries')->get()), [$token, 'persona@example.com', 'Persona Demo']);

    $person = new Browser;
    $person->get('/sanctum/csrf-cookie');
    $person->post('/auth/activate', ['token' => $token, 'password' => 'frase nueva ficticia'])->assertNoContent();

    expect($browser->get(USERS.'/'.$user->id)->json('data.activatedAt'))->toBeString();
    $browser->post(USERS."/{$user->id}/activation-link")->assertConflict()->assertJsonPath('error.code', 'USER_ALREADY_ACTIVATED');
});

it('un enlace nuevo reemplaza al anterior', function (): void {
    $browser = signedInAs(platformAdministrator());
    $first = $browser->post(USERS, ['name' => 'Persona', 'email' => 'persona@example.com'])->assertCreated();
    $second = $browser->post(USERS.'/'.$first->json('data.user.id').'/activation-link')->assertCreated();
    $person = new Browser;
    $person->get('/sanctum/csrf-cookie');
    $activate = fn (mixed $url): TestResponse => $person->post('/auth/activate', ['token' => Str::after(is_string($url) ? $url : '', '#token='), 'password' => 'frase nueva ficticia']);

    $activate($first->json('data.activation.url'))->assertUnprocessable();
    $activate($second->json('data.url'))->assertNoContent();
});

it('no permite restablecer por la web a un administrador en recuperación', function (): void {
    $browser = signedInAs(platformAdministrator());
    $other = platformAdministrator();
    app(RecoverPlatformAdministrator::class)($other->id);
    $token = DB::table('activation_tokens')->sole();

    $browser->post(USERS."/{$other->id}/activation-link")->assertConflict()->assertJsonPath('error.code', 'USER_ALREADY_ACTIVATED');

    expect(DB::table('activation_tokens')->sole())->toEqual($token);
});

it('rechaza un correo repetido, también con otras mayúsculas, sin dejar cambios', function (): void {
    $existing = User::factory()->create(['email' => 'ocupado@example.com']);
    $user = User::factory()->create(['name' => 'Nombre anterior']);
    $browser = signedInAs(platformAdministrator());

    foreach ([
        $browser->post(USERS, ['name' => 'Otra', 'email' => 'OCUPADO@example.com']),
        // El estado se cambia antes que el correo: también debe revertirse.
        patchUser($browser, $user, ['name' => 'Nombre nuevo', 'email' => 'Ocupado@example.com', 'status' => 'inactive']),
    ] as $response) {
        $response->assertUnprocessable()->assertJsonPath('error.details.fields', ['email' => ['Ya existe una cuenta con ese correo.']]);
    }

    expect($user->refresh()->name)->toBe('Nombre anterior')->and($user->status)->toBe(Status::Active)
        ->and(User::query()->where('email', $existing->email)->count())->toBe(1)
        ->and(auditedChanges())->toBe([]);
});

it('edita los datos y audita qué cambió, sin sus valores', function (): void {
    $admin = platformAdministrator();
    $browser = signedInAs($admin);
    $user = User::factory()->withPassword()->create(['name' => 'Antes', 'email' => 'antes@example.com']);
    $session = signedInAs($user);

    patchUser($browser, $user, ['name' => 'Después', 'email' => 'Despues@example.com'])->assertOk()
        ->assertJsonPath('data.name', 'Después')->assertJsonPath('data.email', 'despues@example.com');
    // Repetirlo no cambia nada.
    patchUser($browser, $user, ['name' => 'Después', 'email' => 'despues@example.com', 'status' => 'active'])->assertOk();

    expect(auditedChanges())->toEqualCanonicalizing([
        ['user.updated', $admin->id, $user->id, '{"field":"name"}'],
        ['user.updated', $admin->id, $user->id, '{"field":"email"}'],
    ]);
    $session->get('/api/v1/me')->assertOk()->assertJsonPath('data.name', 'Después');
});

it('cambiar el correo invalida el enlace que se entregó a la dirección anterior', function (array $changes, int $status): void {
    $browser = signedInAs(platformAdministrator());
    $created = $browser->post(USERS, ['name' => 'Persona', 'email' => 'equivocado@example.com'])->assertCreated();
    $user = User::query()->where('email', 'equivocado@example.com')->sole();
    patchUser($browser, $user, $changes)->assertOk();
    $person = new Browser;
    $person->get('/sanctum/csrf-cookie');

    $person->post('/auth/activate', ['token' => Str::after((string) $created->json('data.activation.url'), '#token='), 'password' => 'frase nueva ficticia'])->assertStatus($status);
})->with([
    'otro correo' => [['email' => 'correcto@example.com'], 422],
    'el mismo correo' => [['email' => 'Equivocado@example.com', 'name' => 'Otro nombre'], 204],
]);

it('desactivar retira el acceso de inmediato y conserva las membresías', function (): void {
    $browser = signedInAs(platformAdministrator());
    $membership = Membership::factory()->for(User::factory()->withPassword())->role(Role::OrganizationAdmin)->create();
    $session = signedInAs($membership->user);

    patchUser($browser, $membership->user, ['status' => 'inactive'])->assertOk()->assertJsonPath('data.status', 'inactive');
    $session->get('/api/v1/me')->assertUnauthorized();
    patchUser($browser, $membership->user, ['status' => 'active'])->assertOk()->assertJsonPath('data.status', 'active');
    $session->get('/api/v1/me')->assertUnauthorized();

    expect($membership->refresh()->status)->toBe(Status::Active)
        ->and(signedInAs($membership->user)->get('/api/v1/me')->json('data.memberships'))->toHaveCount(1);
});

it('protege al último administrador de plataforma, también de sí mismo', function (): void {
    $admin = platformAdministrator();
    $browser = signedInAs($admin);

    patchUser($browser, $admin, ['name' => 'Otro nombre', 'status' => 'inactive'])->assertConflict()->assertJsonPath('error.code', 'LAST_PLATFORM_ADMIN');
    expect($admin->refresh()->status)->toBe(Status::Active)->and($admin->name)->not->toBe('Otro nombre')->and(auditedChanges())->toBe([]);

    platformAdministrator();
    patchUser($browser, $admin, ['status' => 'inactive'])->assertOk();
    $browser->get(USERS)->assertUnauthorized();
});

it('deniega todas las rutas de plataforma a quien no la administra', function (Role $role): void {
    $member = Membership::factory()->for(User::factory()->withPassword())->role($role)->create();
    $browser = signedInAs($member->user);
    $user = User::factory()->create();
    $before = DB::table('users')->orderBy('id')->get();
    $routes = array_filter(Route::getRoutes()->getRoutes(), fn (RoutingRoute $route): bool => str_starts_with($route->uri(), 'api/v1/platform'));
    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            foreach ([$user->id, 'inexistente'] as $id) {
                $browser->request($method, '/'.preg_replace('/\{\w+}/', $id, $route->uri()), $method === 'GET' ? [] : ['name' => 'X', 'status' => 'inactive'], ['X-Organization-Id' => $member->organization_id])
                    ->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
            }
        }
    }

    expect(DB::table('users')->orderBy('id')->get())->toEqual($before);
})->with(Role::cases());

it('rechaza los datos no válidos sin repetirlos', function (string $method, array $data, array $fields): void {
    $browser = signedInAs(platformAdministrator());
    $uri = $method === 'POST' ? USERS : USERS.'/'.User::factory()->create()->id;
    $before = DB::table('users')->orderBy('id')->get();

    $response = $browser->request($method, $uri, $data)->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_FAILED');

    expectWithout((string) $response->getContent(), ['valor-rechazado', 'validation.']);
    expect(array_keys((array) $response->json('error.details.fields')))->toEqualCanonicalizing($fields)
        ->and(DB::table('users')->orderBy('id')->get())->toEqual($before);
})->with([
    'alta vacía' => ['POST', [], ['name', 'email']],
    'nombre en blanco' => ['POST', ['name' => '   ', 'email' => 'a@example.com'], ['name']],
    'nombre largo' => ['POST', ['name' => str_repeat('x', 121), 'email' => 'a@example.com'], ['name']],
    'nombre con varias líneas' => ['POST', ['name' => "valor-rechazado\notra", 'email' => 'a@example.com'], ['name']],
    'tipos incorrectos' => ['POST', ['name' => ['valor-rechazado'], 'email' => 5], ['name', 'email']],
    'correo no válido' => ['POST', ['name' => 'Persona', 'email' => 'valor-rechazado'], ['email']],
    'alta con contraseña' => ['POST', ['name' => 'Persona', 'email' => 'a@example.com', 'password' => 'valor-rechazado'], ['password']],
    'cambio vacío' => ['PATCH', [], ['body']],
    'estado desconocido' => ['PATCH', ['status' => 'valor-rechazado'], ['status']],
    'dato nulo' => ['PATCH', ['name' => null], ['name']],
    'intento de promoverse' => ['PATCH', ['name' => 'Persona', 'isPlatformAdmin' => true], ['isPlatformAdmin']],
    'intento de activarse' => ['PATCH', ['activatedAt' => '2026-01-01T00:00:00Z', 'session_version' => 0], ['activatedAt', 'session_version']],
]);

it('no lee los cambios de la dirección', function (): void {
    $user = User::factory()->create();
    $browser = signedInAs(platformAdministrator());

    $browser->request('PATCH', USERS."/{$user->id}?status=inactive", ['name' => 'Otro nombre'])->assertOk();

    expect($user->refresh()->status)->toBe(Status::Active);
});

it('recorre la lista sin repetir ni omitir, aunque los datos cambien entre páginas', function (): void {
    $browser = signedInAs(platformAdministrator());
    $users = User::factory()->count(6)->create();
    $expected = User::query()->orderBy('id')->pluck('id')->all();
    $found = [];
    $cursor = '';

    do {
        $page = $browser->get(USERS.'?limit=3'.$cursor);
        array_push($found, ...listedIds($page));
        User::query()->whereKey($users->first()?->id)->update(['name' => 'ZZZ '.count($found)]);
        $cursor = '&cursor='.$page->json('meta.nextCursor');
    } while ($page->json('meta.hasMore'));

    expect($found)->toBe($expected)->and($page->json('meta'))->toBe(['nextCursor' => null, 'hasMore' => false]);
});

it('filtra por estado, nombre o correo', function (): void {
    $ana = User::factory()->create(['name' => 'Ana Demo', 'email' => 'primera@example.com']);
    $luis = User::factory()->inactive()->create(['name' => 'Luis Demo', 'email' => 'segunda@example.com']);
    $browser = signedInAs(platformAdministrator());

    expect(listedIds($browser->get(USERS.'?q=ana%20d')))->toBe([$ana->id])
        ->and(listedIds($browser->get(USERS.'?q=SEGUNDA@')))->toBe([$luis->id])
        ->and(listedIds($browser->get(USERS.'?q=Demo&status=inactive')))->toBe([$luis->id])
        // La búsqueda no debe anular el filtro de estado.
        ->and(listedIds($browser->get(USERS.'?q=segunda&status=active')))->toBe([])
        ->and(listedIds($browser->get(USERS.'?q=sin-resultados')))->toBe([])
        // Un comodín se busca como texto.
        ->and(listedIds($browser->get(USERS.'?q=%25')))->toBe([])
        ->and(listedIds($browser->get(USERS.'?q=_')))->toBe([])
        ->and(listedIds($browser->get(USERS.'?q=')))->toHaveCount(3);
});

it('rechaza los parámetros no válidos de la lista', function (string $query, string $field): void {
    signedInAs(platformAdministrator())->get(USERS.'?'.$query)->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')->assertJsonStructure(['error' => ['details' => ['fields' => [$field]]]]);
})->with([
    ['limit=0', 'limit'], ['limit=101', 'limit'], ['limit=x', 'limit'], ['status=borrado', 'status'], ['q[]=x', 'q'], ['cursor[]=x', 'cursor'], ['cursor=ilegible', 'cursor'],
    'cursor vacío' => ['cursor='.base64_encode('{}'), 'cursor'],
    'cursor sin dirección' => ['cursor='.base64_encode('{"id":"01jex000000000000000000000"}'), 'cursor'],
    'cursor con otra columna' => ['cursor='.base64_encode('{"password":"x","_pointsToNextItems":true}'), 'cursor'],
]);

it('no expone contraseñas ni datos internos', function (): void {
    $user = User::factory()->withPassword()->create();
    $browser = signedInAs(platformAdministrator());

    foreach ([USERS, USERS.'/'.$user->id] as $uri) {
        $response = $browser->get($uri)->assertOk();
        expectWithout((string) $response->getContent(), ['argon2', 'assword', 'ession']);
        expect($response->headers->get('Cache-Control'))->toContain('no-store');
    }
});

it('no cambia nada si no se puede auditar', function (AuditAction $fails, Closure $request): void {
    $user = User::factory()->create(['name' => 'Antes']);
    $browser = signedInAs(platformAdministrator());
    $before = [DB::table('users')->orderBy('id')->get(), DB::table('activation_tokens')->get()];
    app()->bind(AuditTrail::class, fn (): AuditTrail => new class($fails) implements AuditTrail
    {
        public function __construct(private readonly AuditAction $fails) {}

        public function record(AuditEvent $event): void
        {
            $event->action === $this->fails ? throw new RuntimeException('sin auditoría') : (new DatabaseAuditTrail)->record($event);
        }
    });

    $request($browser, $user)->assertInternalServerError();

    expect([DB::table('users')->orderBy('id')->get(), DB::table('activation_tokens')->get()])->toEqual($before)->and(auditedChanges())->toBe([]);
})->with([
    'alta' => [AuditAction::UserCreated, fn (Browser $browser): TestResponse => $browser->post(USERS, ['name' => 'Persona', 'email' => 'p@example.com'])],
    'enlace del alta' => [AuditAction::UserActivationIssued, fn (Browser $browser): TestResponse => $browser->post(USERS, ['name' => 'Persona', 'email' => 'p@example.com'])],
    'edición junto con el estado' => [AuditAction::UserUpdated, fn (Browser $browser, User $user): TestResponse => patchUser($browser, $user, ['name' => 'Después', 'status' => 'inactive'])],
]);
