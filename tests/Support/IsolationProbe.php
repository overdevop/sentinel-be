<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Identity\Contracts\OrganizationContext;
use App\Modules\Identity\Contracts\Permission;
use App\Modules\Identity\Contracts\ProjectAccess;
use App\Modules\Identity\Contracts\SensitivePermission;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Closure;
use Database\Factories\Identity\UserFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use LogicException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

/**
 * Comprueba el aislamiento de un endpoint con solicitudes reales. La guía está en tests/README.md.
 *
 * Devuelve los problemas que encuentra, por lo que una lista vacía significa que el endpoint está aislado.
 */
final class IsolationProbe
{
    private const string UNKNOWN = '01jex000000000000000000000';

    /** @var list<string> */
    private array $problems = [];

    private readonly bool $listing;

    private readonly bool $targetsProject;

    /** Proyecto al que se dirigen las solicitudes. */
    private string $project = self::UNKNOWN;

    /**
     * @param  string  $uri  Usa {id} para el registro y {project} para el proyecto. {project} también se admite en el cuerpo
     * @param  Closure(string $organizationId, string $projectId): Model  $create  Crea un registro en esa organización y proyecto
     * @param  array<string, mixed>|Closure(): array<string, mixed>  $body  Usa un closure si contiene valores únicos
     */
    private function __construct(
        private readonly string $method,
        private readonly string $uri,
        private readonly Permission $permission,
        private readonly Closure $create,
        private readonly array|Closure $body,
    ) {
        $this->targetsProject = str_contains($uri.json_encode($this->body()), '{project}');
        $this->listing = $method === 'GET' && ! str_contains($uri, '{id}');
    }

    /**
     * @param  Closure(string $organizationId, string $projectId): Model  $create
     * @param  array<string, mixed>|Closure(): array<string, mixed>  $body  Usa un closure si contiene valores únicos
     * @param  bool  $perProject  El endpoint también exige que el proyecto esté asignado
     * @return list<string>
     */
    public static function problems(string $method, string $uri, Permission $permission, Closure $create, array|Closure $body = [], bool $perProject = false): array
    {
        $probe = new self($method, $uri, $permission, $create, $body);
        $probe->run($perProject);

        return array_values(array_unique($probe->problems));
    }

    private function run(bool $perProject): void
    {
        if ($perProject && ! $this->targetsProject && ! $this->listing && ! str_contains($this->uri, '{id}')) {
            throw new LogicException('Indica con {project} el proyecto en el que se crea el registro.');
        }

        $role = array_find(Role::cases(), fn (Role $role): bool => $role->allows($this->permission));

        if ($role === null) {
            $this->problems[] = 'ningún rol concede el permiso';

            return;
        }

        [$a, $b] = [Organization::factory()->create(), Organization::factory()->create()];
        [$assigned, $unassigned] = [self::id(), self::id()];
        $this->project = $assigned;
        app()->instance(ProjectAccess::class, self::only($assigned));
        $own = $this->record($a, $assigned);
        $foreign = $this->record($b, $assigned);
        $member = $this->member($a, $role);

        $this->rejectsWithoutAccess($member, $role, $a, $b, $own, $foreign);

        // Pertenecer a las dos organizaciones no permite mezclarlas: cuenta la activa.
        $both = $this->member($a, $role);
        Membership::factory()->for($both->user)->for($b)->role($role)->create();

        foreach (['otra organización' => $member, 'otra organización propia' => $both] as $case => $user) {
            // La organización de una creación es la activa, así que una respuesta correcta puede añadir una fila en ella.
            $this->hides($foreign, $own, $this->browser($user), $a, $case, mayCreate: true);
        }

        $hidden = $perProject ? $this->record($a, $unassigned) : null;

        if ($hidden !== null) {
            $this->project = $unassigned;
            $browser = $this->browser($member);
            $this->hides($hidden, $own, $browser, $a, 'un proyecto sin asignar', mayCreate: false);

            if ($this->targetsProject) {
                $this->expectError($this->attempt('un acceso a un proyecto sin asignar', $browser, $a->id, $hidden, $own), 404, 'NOT_FOUND', 'en un proyecto sin asignar');
            }

            $this->project = $assigned;
        }

        // Al final, porque puede eliminar el registro. Sin este control, un endpoint que siempre falla parecería aislado.
        $others = fn (): array => array_filter($this->rows($own), fn (array $row): bool => $row['organization_id'] !== $a->id);
        $unassignedRow = fn (): ?array => $hidden === null ? null : $this->rows($own)[self::key($hidden)] ?? null;
        $before = $others();
        $hiddenBefore = $unassignedRow();
        $response = $this->send($this->browser($member), $a->id, $own);
        $this->expect($others() === $before, 'el acceso legítimo modifica datos de otra organización');
        $this->expect($unassignedRow() === $hiddenBefore, 'el acceso legítimo modifica datos de un proyecto sin asignar');
        $this->expect(! self::mentions($response, $foreign, $own), 'el acceso legítimo muestra datos de otra organización');
        $this->expect($hidden === null || ! self::mentions($response, $hidden, $own), 'el acceso legítimo muestra datos de un proyecto sin asignar');
        $this->expect($response->isSuccessful(), "el acceso legítimo responde {$response->getStatusCode()}");
        $this->expect(! $this->listing || self::mentions($response, $own, $foreign), 'la lista no incluye el registro propio');
    }

    private function rejectsWithoutAccess(Membership $member, Role $role, Organization $a, Organization $b, Model $own, Model $foreign): void
    {
        $anonymous = new Browser;
        $anonymous->get('/sanctum/csrf-cookie');
        $send = fn (Browser $browser, ?string $organizationId, Model $record): TestResponse => $this->attempt('una solicitud sin acceso', $browser, $organizationId, $record, $own);
        $this->expectError($send($anonymous, $a->id, $own), 401, 'UNAUTHENTICATED', 'sin sesión');

        $browser = $this->browser($member);
        $status = $send($browser, null, $own)->getStatusCode();
        $this->expect($status >= 400 && $status < 500, "sin X-Organization-Id responde {$status}");

        // Todas reciben la misma respuesta, para no revelar si la organización existe.
        $inactive = Organization::factory()->inactive()->create();
        $former = $this->member($a, $role);
        $former->status = Status::Inactive;
        $former->save();

        foreach ([
            'con una organización inexistente' => $send($browser, self::UNKNOWN, $own),
            'con el encabezado de otra organización' => $send($browser, $b->id, $foreign),
            'con una organización inactiva' => $send($this->browser($this->member($inactive, $role)), $inactive->id, $own),
            'con una membresía inactiva' => $send($this->browser($former), $a->id, $own),
        ] as $case => $response) {
            $this->expectError($response, 403, 'ORGANIZATION_ACCESS_DENIED', $case);
        }

        $disabled = $this->member($a, $role);
        $session = $this->browser($disabled);
        $disabled->user->status = Status::Inactive;
        $disabled->user->save();
        $this->expectError($send($session, $a->id, $own), 401, 'UNAUTHENTICATED', 'con un usuario desactivado y la sesión abierta');

        foreach (Role::cases() as $denied) {
            if (! $denied->allows($this->permission)) {
                $this->expectError($send($this->browser($this->member($a, $denied)), $a->id, $own), 403, 'FORBIDDEN', "con el rol {$denied->value}");
            }
        }
    }

    /** El registro no aparece ni se distingue de uno inexistente, tampoco si la solicitud indica otra organización. */
    private function hides(Model $record, Model $own, Browser $browser, Organization $active, string $case, bool $mayCreate): void
    {
        $owner = $record->getAttribute('organization_id');
        $send = fn (?Model $target, array $data = []): TestResponse => $this->attempt("un acceso a {$case}", $browser, $active->id, $target, $own, $data, $mayCreate);

        foreach ([[], ['organizationId' => $owner], ['organization_id' => $owner]] as $data) {
            $this->expect(! self::mentions($send($record, $data), $record, $own), "muestra datos de {$case}");
        }

        if (str_contains($this->uri, '{id}')) {
            $response = $send($record);
            $this->expectError($response, 404, 'NOT_FOUND', "con un registro de {$case}");
            $unknown = $send(null);
            $this->expect(self::error($response) === self::error($unknown), "distingue un registro de {$case} de uno inexistente");
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function send(Browser $browser, ?string $organizationId, ?Model $record, array $data = []): TestResponse
    {
        $uri = str_replace(['{id}', '{project}'], [$record === null ? self::UNKNOWN : self::key($record), $this->project], $this->uri);
        $body = $this->body();
        array_walk_recursive($body, function (mixed &$value): void {
            $value = $value === '{project}' ? $this->project : $value;
        });

        return $browser->request($this->method, $uri, [...$body, ...$data], $organizationId === null ? [] : ['X-Organization-Id' => $organizationId]);
    }

    /** @return array<string, mixed> */
    private function body(): array
    {
        return $this->body instanceof Closure ? ($this->body)() : $this->body;
    }

    /**
     * Solicitud que no debe modificar ningún dato, tampoco de la organización activa.
     *
     * @param  array<string, mixed>  $data
     * @param  bool  $mayCreate  Admite filas nuevas en la organización activa, solo si es una creación y la respuesta es correcta
     * @return TestResponse<Response>
     */
    private function attempt(string $case, Browser $browser, ?string $organizationId, ?Model $record, Model $own, array $data = [], bool $mayCreate = false): TestResponse
    {
        $before = $this->rows($own);
        $response = $this->send($browser, $organizationId, $record, $data);
        $after = $this->rows($own);

        if ($mayCreate && $this->method !== 'GET' && ! str_contains($this->uri, '{id}') && $response->isSuccessful()) {
            $after = array_filter($after, fn (array $row, string $id): bool => isset($before[$id]) || $row['organization_id'] !== $organizationId, ARRAY_FILTER_USE_BOTH);
        }

        $this->expect($after === $before, "{$case} modifica datos");

        return $response;
    }

    private function expect(bool $condition, string $problem): void
    {
        if (! $condition) {
            $this->problems[] = $problem;
        }
    }

    /** @param TestResponse<Response> $response */
    private function expectError(TestResponse $response, int $status, string $code, string $case): void
    {
        $this->expect(self::error($response)[0] === $status && (self::error($response)[1]['code'] ?? null) === $code, "{$case} responde {$response->getStatusCode()} y no {$status} {$code}");
    }

    /**
     * Estado y error, sin el identificador de la solicitud.
     *
     * @param  TestResponse<Response>  $response
     * @return array{int, array<string, mixed>}
     */
    private static function error(TestResponse $response): array
    {
        $content = json_decode((string) $response->getContent(), true);
        $error = is_array($content) && is_array($content['error'] ?? null) ? $content['error'] : [];
        unset($error['requestId']);

        return [$response->getStatusCode(), $error];
    }

    /**
     * Busca los identificadores y textos que distinguen un registro del otro. Los comunes, como el proyecto, no
     * demuestran nada. Los cortos se ignoran, porque pueden coincidir por casualidad.
     *
     * @param  TestResponse<Response>  $response
     */
    private static function mentions(TestResponse $response, Model $record, Model $other): bool
    {
        $content = (string) $response->getContent();
        $values = array_filter($record->getAttributes(), fn (mixed $value, string $name): bool => $name !== 'organization_id' && is_string($value) && strlen($value) >= 8 && $value !== $other->getAttribute($name), ARRAY_FILTER_USE_BOTH);

        return array_any($values, fn (mixed $value): bool => str_contains($content, trim((string) json_encode($value), '"')));
    }

    private function record(Organization $organization, string $projectId): Model
    {
        $record = app(OrganizationContext::class)->run($organization->id, fn (): Model => ($this->create)($organization->id, $projectId));

        return $record->getAttribute('organization_id') === $organization->id ? $record : throw new LogicException('El registro de prueba no pertenece a la organización indicada.');
    }

    /** @return array<string, array<string, mixed>> todas las filas de la tabla, por identificador */
    private function rows(Model $record): array
    {
        return DB::table($record->getTable())->orderBy($record->getKeyName())->get()
            ->mapWithKeys(fn (stdClass $row): array => [$row->{$record->getKeyName()} => (array) $row])->all();
    }

    private function member(Organization $organization, Role $role): Membership
    {
        return Membership::factory()->for($organization)->for(User::factory()->withPassword())->role($role)->create()->load('user');
    }

    private function browser(Membership $member): Browser
    {
        $browser = new Browser;
        $browser->login($member->user->email, UserFactory::PASSWORD)->assertNoContent();

        return $browser;
    }

    private static function key(Model $record): string
    {
        $key = $record->getKey();

        return is_string($key) ? $key : throw new LogicException('El registro de prueba no tiene un identificador de texto.');
    }

    private static function id(): string
    {
        return strtolower((string) Str::ulid());
    }

    private static function only(string $assigned): ProjectAccess
    {
        return new class($assigned) implements ProjectAccess
        {
            public function __construct(private readonly string $assigned) {}

            public function isAssigned(string $projectId): bool
            {
                return $projectId === $this->assigned;
            }

            public function isGranted(SensitivePermission $permission, string $projectId): bool
            {
                return $this->isAssigned($projectId);
            }
        };
    }
}
