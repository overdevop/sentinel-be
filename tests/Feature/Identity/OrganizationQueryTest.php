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
use Illuminate\Database\Query\JoinClause;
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

/*
 * La nota de B tiene la misma posición que la de A: cualquiera de estas lecturas la devolvería o revelaría que existe.
 */
dataset('lecturas de otras tablas', [
    'join con la misma tabla' => [fn () => notes()->join('organization_notes as other', 'other.position', '=', 'organization_notes.position')->select('other.text')->get()],
    'join con un closure' => [fn () => notes()->join('organization_notes as other', fn (JoinClause $join) => $join->on('other.position', '=', 'organization_notes.position'))->get()],
    'leftJoin' => [fn () => notes()->leftJoin('organization_notes as other', 'other.position', '=', 'organization_notes.position')->get()],
    'crossJoin' => [fn () => notes()->crossJoin('organization_notes as other')->get()],
    'joinSub' => [fn () => notes()->joinSub(DB::table('organization_notes'), 'other', 'other.position', '=', 'organization_notes.position')->get()],
    'joinSub con un modelo de la organización' => [fn () => notes()->joinSub(notes(), 'other', 'other.position', '=', 'organization_notes.position')->get()],
    'joinLateral' => [fn () => notes()->joinLateral(DB::table('organization_notes'), 'other')->get()],
    'join sobre la consulta limitada' => [fn () => notes()->toBase()->crossJoin('organization_notes as other')->get()],
    'join y existencia' => [fn () => notes()->crossJoin('organization_notes as other')->exists()],
    'join y conteo' => [fn () => notes()->crossJoin('organization_notes as other')->count()],
    'join y cursor' => [fn () => notes()->crossJoin('organization_notes as other')->cursor()->all()],
    'join y paginación' => [fn () => notes()->crossJoin('organization_notes as other')->paginate()],
    'relación con tabla intermedia' => [fn () => notes()->sole()->throughOrganization()->get()],
    'whereExists con un closure' => [fn () => notes()->whereExists(fn (QueryBuilder $query) => $query->from('organization_notes', 'other')->where('other.text', 'nota de B'))->get()],
    'whereNotExists con un closure' => [fn () => notes()->whereNotExists(fn (QueryBuilder $query) => $query->from('organization_notes', 'other')->where('other.text', 'nota de B'))->get()],
    'whereExists con otra consulta' => [fn () => notes()->whereExists(DB::table('organization_notes', 'other'))->get()],
    'whereIn con un closure' => [fn () => notes()->whereIn('position', fn (QueryBuilder $query) => $query->select('position')->from('organization_notes', 'other'))->get()],
    'whereIn con otra consulta' => [fn () => notes()->whereIn('position', DB::table('organization_notes', 'other')->select('position'))->get()],
    'whereIn con un modelo sin filtro' => [fn () => notes()->whereIn('organization_id', Organization::query()->select('id'))->get()],
    'where con un closure' => [fn () => notes()->where('position', '=', fn (QueryBuilder $query) => $query->selectRaw('max(position)')->from('organization_notes', 'other'))->get()],
    'subconsulta como columna' => [fn () => notes()->where(fn (QueryBuilder $query) => $query->selectRaw('count(*)')->from('organization_notes', 'other'), '>', 1)->get()],
    'dentro de un grupo' => [fn () => notes()->where(fn (Builder $query) => $query->whereExists(DB::table('organization_notes', 'other')))->get()],
    'dentro de un grupo interno' => [fn () => notes()->whereNested(fn (QueryBuilder $query) => $query->whereIn('position', DB::table('organization_notes', 'other')->select('position')))->get()],
    'dentro de un grupo de having' => [fn () => notes()->groupBy('id')->having(fn (QueryBuilder $query) => $query->whereExists(DB::table('organization_notes', 'other')))->get()],
    'selectSub con un closure' => [fn () => notes()->selectSub(fn (QueryBuilder $query) => $query->selectRaw('max(text)')->from('organization_notes', 'other'), 'leaked')->get()],
    'addSelect con un closure' => [fn () => notes()->addSelect(['leaked' => fn (QueryBuilder $query) => $query->selectRaw('max(text)')->from('organization_notes', 'other')])->get()],
    'selectSub con SQL' => [fn () => notes()->selectSub('select max(text) from organization_notes', 'leaked')->get()],
    'orderBy con otra consulta' => [fn () => notes()->orderBy(DB::table('organization_notes', 'other')->selectRaw('max(text)'))->get()],
    'fromSub con un closure' => [fn () => notes()->fromSub(fn (QueryBuilder $query) => $query->from('organization_notes'), 'organization_notes')->get()],
    'union con otra consulta' => [fn () => notes()->union(DB::table('organization_notes'))->get()],
    'union con un closure' => [fn () => notes()->union(fn (QueryBuilder $query) => $query->from('organization_notes'))->get()],
    'unionAll con el constructor interno' => [fn () => notes()->unionAll(notes()->getQuery())->get()],
    'update con otra consulta' => [fn () => notes()->update(['text' => DB::table('organization_notes', 'other')->selectRaw('max(text)')])],
    'subconsulta propia con un join' => [fn () => notes()->whereExists(notes()->crossJoin('organization_notes as other'))->get()],
    'whereHas con un modelo sin filtro' => [fn () => notes()->whereHas('organization')->get()],
    'has con conteo y un modelo sin filtro' => [fn () => notes()->has('organization', '>=', 2)->get()],
    'has con una relación ya creada' => [fn () => notes()->has((new OrganizationNote)->organization(), '>=', 2)->get()],
    'withCount con un modelo sin filtro' => [fn () => notes()->withCount('organization')->get()],
    'withExists con un modelo sin filtro' => [fn () => notes()->withExists('organization')->get()],
]);

it('rechaza leer otras tablas con un join o una subconsulta', function (Closure $read): void {
    $data = new TwoOrganizations;
    $before = $data->rows();

    expect(fn () => $data->inA($read))->toThrow(UnsafeOrganizationQuery::class)->and($data->rows())->toBe($before);
})->with('lecturas de otras tablas');

it('rechaza los join y las subconsultas sin organización', function (Closure $read): void {
    new TwoOrganizations;

    expect($read)->toThrow(LogicException::class);
})->with('lecturas de otras tablas');

it('limita también la subconsulta de otro modelo de la organización', function (Closure $read, mixed $expected): void {
    $data = new TwoOrganizations;

    expect($data->inA($read))->toBe($expected)->and($read)->toThrow(MissingOrganizationContext::class);
})->with([
    // Con B habría dos notas en la misma posición.
    'whereHas' => [fn () => notes()->whereHas('samePosition', fn (Builder $query) => $query->where('text', 'nota de B'))->count(), 0],
    'has con conteo' => [fn () => notes()->has('samePosition', '>=', 2)->count(), 0],
    'withCount' => [fn () => notes()->withCount('samePosition')->get()->map(fn (OrganizationNote $note) => (int) $note->getAttribute('same_position_count'))->all(), [1]],
    'withExists' => [fn () => notes()->withExists(['samePosition' => fn (Builder $query) => $query->where('text', 'nota de B')])->get()->map(fn (OrganizationNote $note) => $note->getAttribute('same_position_exists'))->all(), [false]],
    'whereExists' => [fn () => notes()->whereExists(notes()->where('text', 'nota de B'))->count(), 0],
    'whereIn' => [fn () => notes()->whereIn('position', notes()->select('position'))->pluck('text')->all(), ['nota de A']],
    'relación cargada' => [fn () => notes()->with('samePosition')->sole()->samePosition->pluck('text')->all(), ['nota de A']],
    'modelo sin filtro cargado' => [fn () => notes()->with('organization')->sole()->organization()->count(), 1],
]);

it('no ejecuta en una organización una consulta preparada en otra', function (Closure $prepare): void {
    $data = new TwoOrganizations;
    $query = $data->inA($prepare);
    $inB = fn (Closure $run): mixed => app(OrganizationContext::class)->run($data->b, fn (): mixed => $run());

    expect(fn () => $inB(fn () => $query->get()))->toThrow(UnsafeOrganizationQuery::class)
        ->and(fn () => $query->get())->toThrow(MissingOrganizationContext::class);
})->with([
    'sin limitar todavía' => [fn () => notes()],
    'ya limitada' => [fn () => notes()->toBase()],
    'selectSub' => [fn () => notes()->selectSub(notes()->select('text')->limit(1), 'leaked')],
    'whereIn' => [fn () => notes()->whereIn('position', notes()->select('position'))],
    'withExists' => [fn () => notes()->withExists('samePosition')],
]);

it('no amplía desde otra organización una consulta preparada', function (Closure $extend): void {
    $data = new TwoOrganizations;

    $data->inA(function () use ($data, $extend): void {
        $query = notes();

        expect(fn () => app(OrganizationContext::class)->run($data->b, fn (): mixed => $extend($query)))->toThrow(UnsafeOrganizationQuery::class);
    });
})->with([
    'selectSub' => [fn (Builder $query) => $query->selectSub(notes()->select('text')->limit(1), 'leaked')],
    'whereExists' => [fn (Builder $query) => $query->whereExists(notes())],
    'grupo con subconsulta' => [fn (Builder $query) => $query->where(fn (Builder $group) => $group->whereIn('position', notes()->select('position')))],
    'has con conteo' => [fn (Builder $query) => $query->has((new OrganizationNote)->samePosition(), '>=', 2)],
    'withExists' => [fn (Builder $query) => $query->withExists('samePosition')],
    'union' => [fn (Builder $query) => $query->union(notes())],
]);

it('no crea una consulta sin organización', function (): void {
    expect(fn () => notes())->toThrow(MissingOrganizationContext::class);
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
