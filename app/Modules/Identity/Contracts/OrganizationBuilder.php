<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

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
        $query = $builder->getQuery();

        if (! $query instanceof OrganizationQuery) {
            throw UnsafeOrganizationQuery::unconfined();
        }

        $query->confine();

        return $builder;
    }

    /** Laravel no aplica aquí ningún filtro. */
    public function forceDelete()
    {
        return $this->toBase()->delete();
    }

    /**
     * @param  string  $query
     * @param  array<mixed>  $bindings
     */
    public function fromQuery($query, $bindings = []): never
    {
        throw UnsafeOrganizationQuery::unsupported(__FUNCTION__);
    }
}
