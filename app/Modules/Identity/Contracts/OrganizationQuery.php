<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Database\Query\Processors\Processor;
use Illuminate\Support\Collection;

/**
 * Última barrera antes de la base de datos para las tablas de una organización.
 *
 * Todas las operaciones de Laravel terminan aquí, también las que omiten los filtros globales. Una consulta solo se
 * ejecuta con la forma exacta «organización actual Y (todo lo demás)», y cada fila nueva debe indicar esa organización.
 */
final class OrganizationQuery extends Builder
{
    /** Una subconsulta se convierte en SQL al añadirla: la consulta no sirve para otra organización. */
    private readonly string $organization;

    public function __construct(ConnectionInterface $connection, ?Grammar $grammar = null, ?Processor $processor = null)
    {
        parent::__construct($connection, $grammar, $processor);

        $this->organization = app(OrganizationContext::class)->id();
    }

    /** Limita la consulta. Agrupa las condiciones previas para que ningún OR, tampoco en SQL directo, evite el filtro. */
    public function confine(): void
    {
        $id = $this->currentOrganization();

        if ($this->isConfinedTo($id)) {
            return;
        }

        $conditions = clone $this;
        $this->wheres = [];
        $this->bindings['where'] = [];
        $this->where($this->organizationColumn(), '=', $id)->addNestedWhereQuery($conditions);
    }

    /** Las subconsultas auxiliares de Laravel no son consultas sobre esta tabla. */
    public function newQuery(): Builder
    {
        return new Builder($this->connection, $this->grammar, $this->processor);
    }

    /** Un grupo de condiciones conserva esta protección: también puede contener subconsultas. */
    public function forNestedWhere(): self
    {
        $query = new self($this->connection, $this->grammar, $this->processor);
        $query->from = $this->from;

        return $query;
    }

    public function addNestedWhereQuery($query, $boolean = 'and')
    {
        $this->currentOrganization();

        return parent::addNestedWhereQuery($query, $boolean);
    }

    public function union($query, $all = false)
    {
        $this->ensureSubqueryConfined($query);

        return parent::union($query, $all);
    }

    public function addWhereExistsQuery(Builder $query, $boolean = 'and', $not = false)
    {
        $this->ensureSubqueryConfined($query);

        return parent::addWhereExistsQuery($query, $boolean, $not);
    }

    /** También cubre get(), cursor(), los agregados y el uso como subconsulta. */
    public function toSql()
    {
        $this->ensureConfined();

        return parent::toSql();
    }

    public function exists()
    {
        $this->ensureConfined();

        return parent::exists();
    }

    /** @param  array<string, mixed>  $values */
    public function update(array $values)
    {
        $this->ensureConfined();

        foreach ($values as $column => $value) {
            if (preg_match('/(\A|\.)organization_id\b/i', $column) === 1 && $value !== $this->currentOrganization()) {
                throw new CrossOrganizationAccess($this->table());
            }
        }

        return parent::update($values);
    }

    public function delete($id = null)
    {
        // Con un identificador, Laravel añade la condición después de esta comprobación: queda unida por un AND.
        $this->ensureConfined();

        return parent::delete($id);
    }

    /** @param  array<mixed>  $values */
    public function insert(array $values)
    {
        $this->ensureOwnRows($values);

        return parent::insert($values);
    }

    /** @param  array<mixed>  $values */
    public function insertGetId(array $values, $sequence = null)
    {
        $this->ensureOwnRows([$values]);

        return parent::insertGetId($values, $sequence);
    }

    /** @param  array<mixed>  $values */
    public function insertOrIgnore(array $values)
    {
        $this->ensureOwnRows($values);

        return parent::insertOrIgnore($values);
    }

    /**
     * @param  array<mixed>  $values
     * @return Collection<int, \stdClass>
     */
    public function insertReturning(array $values, array $returning = ['*'])
    {
        $this->ensureOwnRows($values);

        return parent::insertReturning($values, $returning);
    }

    /**
     * @param  array<mixed>  $values
     * @return Collection<int, \stdClass>
     */
    public function insertOrIgnoreReturning(array $values, array $returning = ['*'], array|string|null $uniqueBy = null)
    {
        $this->ensureOwnRows($values);

        return parent::insertOrIgnoreReturning($values, $returning, $uniqueBy);
    }

    /** @param  array<mixed>  $columns */
    public function insertUsing(array $columns, $query): never
    {
        throw UnsafeOrganizationQuery::unsupported(__FUNCTION__);
    }

    /** @param  array<mixed>  $columns */
    public function insertOrIgnoreUsing(array $columns, $query): never
    {
        throw UnsafeOrganizationQuery::unsupported(__FUNCTION__);
    }

    /** @param  array<mixed>  $values */
    public function updateFrom(array $values): never
    {
        throw UnsafeOrganizationQuery::unsupported(__FUNCTION__);
    }

    /**
     * @param  array<mixed>  $attributes
     * @param  array<mixed>|Closure  $values
     */
    public function updateOrInsert(array $attributes, array|callable $values = []): never
    {
        throw UnsafeOrganizationQuery::unsupported(__FUNCTION__);
    }

    /**
     * Si una clave ya existe en otra organización, la base de datos modificaría ese registro.
     *
     * @param  array<mixed>  $values
     * @param  array<mixed>|string  $uniqueBy
     * @param  array<mixed>|null  $update
     */
    public function upsert(array $values, array|string $uniqueBy, ?array $update = null): never
    {
        throw UnsafeOrganizationQuery::unsupported(__FUNCTION__);
    }

    public function truncate(): never
    {
        throw UnsafeOrganizationQuery::unsupported(__FUNCTION__);
    }

    protected function whereSub($column, $operator, $callback, $boolean)
    {
        $this->ensureSubqueryConfined($callback);

        return parent::whereSub($column, $operator, $callback, $boolean);
    }

    /** @return array<mixed> */
    protected function parseSub($query)
    {
        $this->ensureSubqueryConfined($query);

        return parent::parseSub($query);
    }

    /** Solo admite otro modelo de la organización. Un closure, SQL en texto o un modelo sin filtro pueden leer cualquier tabla. */
    public function ensureSubqueryConfined(mixed $query): void
    {
        $this->currentOrganization();
        $query = $query instanceof OrganizationBuilder ? $query->toBase() : $query;

        if (! $query instanceof self) {
            throw UnsafeOrganizationQuery::subquery();
        }

        $query->ensureConfined();
    }

    private function ensureConfined(): void
    {
        // Podrían añadir condiciones justo antes de ejecutar.
        $this->applyBeforeQueryCallbacks();

        // El filtro solo limita la tabla principal, no las que añade un join.
        if ($this->joins !== null && $this->joins !== []) {
            throw UnsafeOrganizationQuery::unsupported('join');
        }

        if (! $this->isConfinedTo($this->currentOrganization())) {
            throw UnsafeOrganizationQuery::unconfined();
        }
    }

    private function isConfinedTo(string $id): bool
    {
        [$filter, $conditions] = [$this->wheres[0] ?? [], $this->wheres[1] ?? null];

        return count($this->wheres) <= 2
            && ($filter['type'] ?? null) === 'Basic'
            && $filter['column'] === $this->organizationColumn()
            && $filter['operator'] === '='
            && $filter['value'] === $id
            && ($this->bindings['where'][0] ?? null) === $id
            && ($conditions === null || ($conditions['type'] === 'Nested' && $conditions['boolean'] === 'and'));
    }

    /** @param  array<mixed>  $values */
    private function ensureOwnRows(array $values): void
    {
        $id = $this->currentOrganization();
        $rows = is_array(array_first($values)) ? $values : [$values];
        $columns = null;

        foreach ($rows as $row) {
            $row = is_array($row) ? $row : [];
            $names = array_keys($row);
            sort($names);
            $columns ??= $names;

            // Laravel toma las columnas de la primera fila: con otras distintas, los valores cambiarían de columna.
            if ($names !== $columns || ($row['organization_id'] ?? null) !== $id) {
                throw new CrossOrganizationAccess($this->table());
            }
        }
    }

    private function currentOrganization(): string
    {
        if (app(OrganizationContext::class)->id() !== $this->organization) {
            throw UnsafeOrganizationQuery::anotherOrganization();
        }

        return $this->organization;
    }

    private function organizationColumn(): string
    {
        return $this->table().'.organization_id';
    }

    /** El alias, si la consulta lo usa. */
    private function table(): string
    {
        if (! is_string($this->from)) {
            throw UnsafeOrganizationQuery::unconfined();
        }

        $parts = preg_split('/\s+as\s+/i', $this->from);

        return $parts === false ? $this->from : (string) end($parts);
    }
}
