<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Consultas de un modelo de una organización.
 *
 * Añade el filtro siempre, aunque se retiren los filtros globales. OrganizationQuery impide ejecutar lo que no lo lleve.
 *
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
final class OrganizationBuilder extends Builder
{
    public function applyScopes()
    {
        $builder = parent::applyScopes();
        $builder = $builder === $this ? clone $this : $builder;
        $builder->organizationQuery()->confine();

        return $builder;
    }

    /** Laravel no aplica aquí ningún filtro. */
    public function forceDelete()
    {
        return $this->toBase()->delete();
    }

    /** Relaciones usadas como subconsulta: has(), whereHas(), withCount(), withExists(). */
    protected function getRelationWithoutConstraints($relation)
    {
        $relation = parent::getRelationWithoutConstraints($relation);

        $this->organizationQuery()->ensureSubqueryConfined($relation->getQuery());

        return $relation;
    }

    /** has() también recibe una relación ya creada, que no pasa por el método anterior. */
    protected function addWhereCountQuery(QueryBuilder $query, $operator = '>=', $count = 1, $boolean = 'and')
    {
        $this->organizationQuery()->ensureSubqueryConfined($query);

        return parent::addWhereCountQuery($query, $operator, $count, $boolean);
    }

    /**
     * @param  string  $query
     * @param  array<mixed>  $bindings
     */
    public function fromQuery($query, $bindings = []): never
    {
        throw UnsafeOrganizationQuery::unsupported(__FUNCTION__);
    }

    private function organizationQuery(): OrganizationQuery
    {
        $query = $this->getQuery();

        return $query instanceof OrganizationQuery ? $query : throw UnsafeOrganizationQuery::unconfined();
    }
}
