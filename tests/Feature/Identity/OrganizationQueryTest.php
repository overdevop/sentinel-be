<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\CrossOrganizationAccess;
use App\Modules\Identity\Contracts\MissingOrganizationContext;
use App\Modules\Identity\Contracts\OrganizationContext;
use App\Modules\Identity\Contracts\OrganizationQuery;
use App\Modules\Identity\Contracts\UnsafeOrganizationQuery;
use App\Modules\Identity\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OrganizationNote;

uses(RefreshDatabase::class);

/**
 * Dos organizaciones con una nota cada una. Los datos se comprueban con SQL directo, sin pasar por el filtro.
 */
final readonly class TwoOrganizations
{
    public string $a;

    public string $b;

    public string $noteA;

    public string $noteB;

    public function __construct()
    {
        [$this->a, $this->b] = [Organization::factory()->create()->id, Organization::factory()->create()->id];
        [$this->noteA, $this->noteB] = [strtolower((string) Str::ulid()), strtolower((string) Str::ulid())];
        DB::table('organization_notes')->insert([
            ['id' => $this->noteA, 'organization_id' => $this->a, 'text' => 'nota de A', 'position' => 1],
            ['id' => $this->noteB, 'organization_id' => $this->b, 'text' => 'nota de B', 'position' => 1],
        ]);
    }

    public function inA(Closure $callback): mixed
    {
        $callback = fn (): mixed => $callback();

        return app(OrganizationContext::class)->run($this->a, $callback);
    }

    /** @return list<array<string, mixed>> */
    public function rows(?string $organization = null): array
    {
        $rows = DB::table('organization_notes')->when($organization, fn (QueryBuilder $query) => $query->where('organization_id', $organization))
            ->orderBy('id')->get();

        return array_values($rows->map(fn (stdClass $row): array => (array) $row)->all());
    }

    /** @return array{id: string, organization_id: string, text: string} */
    public function row(string $organization): array
    {
        return ['id' => strtolower((string) Str::ulid()), 'organization_id' => $organization, 'text' => 'nueva'];
    }
}

/** @return Builder<OrganizationNote> */
function notes(): Builder
{
    return OrganizationNote::query();
}

dataset('escrituras acotadas', [
    'forceDelete' => [fn () => notes()->forceDelete(), 0],
    'forceDelete con alternativa' => [fn () => notes()->where('text', 'x')->orWhere('text', 'like', 'nota%')->forceDelete(), 0],
    'forceDelete con SQL sin paréntesis' => [fn () => notes()->whereRaw("text = 'x' or 1 = 1")->forceDelete(), 0],
    'forceDelete sin filtros globales' => [fn () => notes()->withoutGlobalScopes()->forceDelete(), 0],
    'delete' => [fn () => notes()->delete(), 0],
    'delete sin filtros globales' => [fn () => notes()->withoutGlobalScopes()->delete(), 0],
    'delete con SQL sin paréntesis' => [fn () => notes()->whereRaw("text = 'x' or 1 = 1")->delete(), 0],
    'update' => [fn () => notes()->update(['text' => 'cambiada']), 1],
    'update con SQL sin paréntesis' => [fn () => notes()->whereRaw("text = 'x' or 1 = 1")->update(['text' => 'cambiada']), 1],
    'increment' => [fn () => notes()->increment('position'), 1],
    'decrementEach' => [fn () => notes()->decrementEach(['position' => 1]), 1],
]);

it('una escritura masiva solo afecta a la organización actual', function (Closure $write, int $remaining): void {
    $data = new TwoOrganizations;
    [$before, $foreign] = [$data->rows($data->a), $data->rows($data->b)];

    $data->inA($write);

    expect($data->rows($data->b))->toBe($foreign)
        ->and($data->rows($data->a))->toHaveCount($remaining)
        ->and($data->rows($data->a) === $before)->toBeFalse();
})->with('escrituras acotadas');

it('una escritura masiva sin organización no afecta a nadie', function (Closure $write): void {
    $data = new TwoOrganizations;
    $before = $data->rows();

    expect($write)->toThrow(MissingOrganizationContext::class)->and($data->rows())->toBe($before);
})->with('escrituras acotadas');

dataset('escrituras rechazadas', [
    'truncate' => [fn () => notes()->truncate()],
    'upsert' => [fn (TwoOrganizations $data) => notes()->upsert([['id' => $data->noteB, 'organization_id' => $data->a, 'text' => 'x']], ['id'], ['text'])],
    'updateOrInsert' => [fn (TwoOrganizations $data) => notes()->updateOrInsert(['id' => $data->noteB], ['text' => 'x'])],
    'updateFrom' => [fn () => notes()->updateFrom(['text' => 'x'])],
    'insertUsing' => [fn () => notes()->insertUsing(['id', 'organization_id', 'text'], DB::table('organization_notes'))],
    'insertOrIgnoreUsing' => [fn () => notes()->insertOrIgnoreUsing(['id', 'organization_id', 'text'], DB::table('organization_notes'))],
    'eliminar con el constructor interno' => [fn () => notes()->getQuery()->delete()],
    'eliminar un identificador con el constructor interno' => [fn (TwoOrganizations $data) => notes()->getQuery()->delete($data->noteB)],
    'modificar con el constructor interno' => [fn () => notes()->getQuery()->update(['text' => 'x'])],
    'ampliar una consulta ya limitada' => [fn () => notes()->toBase()->orWhere('text', 'nota de B')->delete()],
    'ampliar con SQL una consulta ya limitada' => [fn () => notes()->toBase()->whereRaw('1 = 1 or 1 = 1')->delete()],
    'ampliar justo antes de ejecutar' => [fn () => notes()->toBase()->beforeQuery(fn (QueryBuilder $query) => $query->orWhere('text', 'nota de B'))->delete()],
    'eliminar con un join' => [fn () => notes()->join('organizations', 'organizations.id', '=', 'organization_notes.organization_id')->delete()],
    'modificar otra tabla con un join' => [fn () => notes()->join('organizations', 'organizations.id', '=', 'organization_notes.organization_id')->update(['organizations.name' => 'x'])],
    'mover a otra organización' => [fn (TwoOrganizations $data) => notes()->update(['organization_id' => $data->b])],
    'mover con la tabla en el nombre' => [fn (TwoOrganizations $data) => notes()->update(['organization_notes.ORGANIZATION_ID' => $data->b])],
    'mover con una expresión' => [fn (TwoOrganizations $data) => notes()->update(['organization_id' => DB::raw('id')])],
    'mover al incrementar' => [fn (TwoOrganizations $data) => notes()->increment('position', 1, ['organization_id' => $data->b])],
    'insertar en otra' => [fn (TwoOrganizations $data) => notes()->insert($data->row($data->b))],
    'insertar una fila ajena entre propias' => [fn (TwoOrganizations $data) => notes()->insert([$data->row($data->a), $data->row($data->b)])],
    'insertar sin indicar la organización' => [fn (TwoOrganizations $data) => notes()->insert(['id' => $data->row($data->a)['id'], 'text' => 'x'])],
    'insertar filas con columnas distintas' => [fn (TwoOrganizations $data) => notes()->insert([
        $data->row($data->a),
        // Los valores se asignan por posición: aquí "id" recibiría otra columna.
        ['a' => 'x', 'organization_id' => $data->a, 'text' => $data->b],
    ])],
    'insertar en otra si no existe' => [fn (TwoOrganizations $data) => notes()->insertOrIgnore($data->row($data->b))],
    'insertar en otra y obtener el identificador' => [fn (TwoOrganizations $data) => notes()->insertGetId($data->row($data->b))],
    'insertar en otra con el constructor interno' => [fn (TwoOrganizations $data) => notes()->getQuery()->insert($data->row($data->b))],
    'insertar en otra y devolver la fila' => [fn (TwoOrganizations $data) => notes()->insertReturning($data->row($data->b))],
    'insertar en otra si no existe y devolver la fila' => [fn (TwoOrganizations $data) => notes()->insertOrIgnoreReturning($data->row($data->b))],
]);

it('rechaza una escritura que no puede garantizar el aislamiento', function (Closure $write): void {
    $data = new TwoOrganizations;
    [$before, $organizations] = [$data->rows(), DB::table('organizations')->orderBy('id')->pluck('name')->all()];
    $thrown = null;

    try {
        $data->inA(fn () => $write($data));
    } catch (UnsafeOrganizationQuery|CrossOrganizationAccess $exception) {
        $thrown = $exception;
    }

    expect($thrown)->not->toBeNull()
        ->and($data->rows())->toBe($before)
        ->and(DB::table('organizations')->orderBy('id')->pluck('name')->all())->toBe($organizations);
})->with('escrituras rechazadas');

it('rechaza las mismas escrituras sin organización', function (Closure $write): void {
    $data = new TwoOrganizations;
    $before = $data->rows();

    expect(fn () => $write($data))->toThrow(LogicException::class)->and($data->rows())->toBe($before);
})->with('escrituras rechazadas');

it('permite insertar varias filas propias', function (): void {
    $data = new TwoOrganizations;

    $data->inA(fn () => notes()->insert([$data->row($data->a), $data->row($data->a)]));

    expect($data->rows($data->a))->toHaveCount(3)->and($data->rows($data->b))->toHaveCount(1);
});

it('una lectura solo devuelve datos de la organización actual', function (Closure $read): void {
    $data = new TwoOrganizations;

    expect($data->inA($read))->toBe(['nota de A'])->and($read)->toThrow(MissingOrganizationContext::class);
})->with([
    'sin filtros globales' => [fn () => notes()->withoutGlobalScopes()->pluck('text')->all()],
    'con SQL sin paréntesis' => [fn () => notes()->whereRaw("text = 'x' or 1 = 1")->pluck('text')->all()],
    'con un cursor' => [fn () => notes()->cursor()->pluck('text')->all()],
    'con un alias' => [fn () => notes()->from('organization_notes as n')->pluck('n.text')->all()],
    'con una unión' => [fn () => notes()->select('text')->union(notes()->select('text'))->get()->pluck('text')->all()],
    'como subconsulta' => [fn () => DB::table('organization_notes')->whereIn('id', notes()->select('id'))->pluck('text')->all()],
    'paginada' => [fn () => notes()->paginate()->pluck('text')->all()],
    'agrupada y paginada' => [fn () => notes()->select('text')->groupBy('text')->paginate()->pluck('text')->all()],
    'por partes' => [function (): array {
        $texts = [];
        notes()->chunkById(1, function ($notes) use (&$texts): void {
            $texts = [...$texts, ...$notes->pluck('text')->all()];
        });

        return $texts;
    }],
]);

it('rechaza una lectura que omite el filtro', function (Closure $read): void {
    $data = new TwoOrganizations;

    expect(fn () => $data->inA($read))->toThrow(UnsafeOrganizationQuery::class);
})->with([
    'constructor interno' => [fn () => notes()->getQuery()->get()],
    'existencia' => [fn () => notes()->getQuery()->exists()],
    'conteo' => [fn () => notes()->getQuery()->count()],
    'cursor' => [fn () => notes()->getQuery()->cursor()->all()],
    'modelos sin filtros' => [fn () => notes()->getModels()],
    'subconsulta' => [fn () => DB::table('organization_notes')->whereIn('id', notes()->getQuery()->select('id'))->get()],
    'consulta ampliada' => [fn () => notes()->toBase()->orWhere('text', 'nota de B')->get()],
    'SQL directo' => [fn () => notes()->fromQuery('select * from organization_notes')],
    'otra tabla calculada' => [fn () => notes()->fromSub(DB::table('organization_notes'), 'n')->get()],
]);

it('no reutiliza una consulta preparada para otra organización', function (): void {
    $data = new TwoOrganizations;
    $query = $data->inA(fn () => notes()->toBase());

    expect(fn () => app(OrganizationContext::class)->run($data->b, fn () => $query->get()))->toThrow(UnsafeOrganizationQuery::class);
});

// Si una versión de Laravel añade otra forma de ejecutar una consulta, esta prueba obliga a decidir cómo protegerla.
it('protege todo método de Laravel que ejecuta una consulta', function (): void {
    $class = new ReflectionClass(QueryBuilder::class);
    $lines = file((string) $class->getFileName()) ?: [];
    // Obtienen su SQL de toSql(), que está protegido.
    $covered = ['runSelect', 'cursor'];
    // No ejecutan nada.
    $harmless = ['toRawSql', 'raw'];
    $found = [];

    foreach ($class->getMethods() as $method) {
        if ($method->getFileName() !== $class->getFileName()) {
            continue;
        }

        $body = implode('', array_slice($lines, (int) $method->getStartLine() - 1, (int) $method->getEndLine() - (int) $method->getStartLine() + 1));

        if (str_contains($body, '$this->connection->') || str_contains($body, '->processInsertGetId(')) {
            $found[] = $method->getName();
        }
    }

    $guarded = array_filter($found, fn (string $name): bool => (new ReflectionMethod(OrganizationQuery::class, $name))->class === OrganizationQuery::class);

    expect(count($found))->toBeGreaterThan(10)
        ->and(array_values(array_diff($found, $guarded, $covered, $harmless)))->toBe([]);
});
