<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Última barrera antes de la base de datos para las tablas de una organización.
 *
 * Todas las operaciones de Laravel terminan aquí, también las que omiten los filtros globales. Una consulta solo se
 * ejecuta con la forma exacta «organización actual Y (todo lo demás)», y cada fila nueva debe indicar esa organización.
 */
final class OrganizationQuery extends Builder
{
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
        $this->ensureWritable();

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
        $this->ensureWritable();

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

    private function ensureWritable(): void
    {
        $this->ensureConfined();

        // Con un join se podrían modificar filas de otra tabla.
        if ($this->joins !== null && $this->joins !== []) {
            throw UnsafeOrganizationQuery::unconfined();
        }
    }

    private function ensureConfined(): void
    {
        // Podrían añadir condiciones justo antes de ejecutar.
        $this->applyBeforeQueryCallbacks();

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
        return app(OrganizationContext::class)->id();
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
