<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Limita un modelo a la organización actual. Lo usa toda tabla con organization_id.
 *
 * Sin contexto, cualquier consulta o escritura lanza un error. No cubre las consultas SQL directas ni las
 * escrituras masivas (insert, upsert), que deben indicar la organización y probar su aislamiento.
 *
 * @phpstan-require-extends Model
 */
trait BelongsToOrganization
{
    /**
     * Toda consulta del modelo empieza aquí, incluidas las que Laravel crea sin filtros globales para guardar, recargar
     * o restaurar. Por eso el filtro no se registra con addGlobalScope().
     *
     * @param  \Illuminate\Database\Query\Builder  $query
     * @return Builder<*>
     */
    public function newEloquentBuilder($query): Builder
    {
        return parent::newEloquentBuilder($query)->withGlobalScope('organization', function (Builder $query): void {
            $query->where($query->qualifyColumn('organization_id'), app(OrganizationContext::class)->id());
        });
    }

    /** Un modelo en cola se recarga sin el filtro. El job debe recibir su identificador y buscarlo. */
    public function getQueueableId(): never
    {
        throw new LogicException('Envía al job el identificador, no el modelo '.static::class.'.');
    }

    /** @param  Builder<static>  $query */
    protected function performInsert(Builder $query): bool
    {
        $this->assignCurrentOrganization();

        return parent::performInsert($query);
    }

    /**
     * @param  Builder<static>  $query
     * @param  array<int, string>|string|null  $uniqueBy
     */
    protected function performInsertOrIgnore(Builder $query, array|string|null $uniqueBy): bool
    {
        $this->assignCurrentOrganization();

        return parent::performInsertOrIgnore($query, $uniqueBy);
    }

    /**
     * Toda modificación o eliminación de un modelo ya cargado pasa por aquí, también sin eventos. El filtro bastaría para
     * no afectar a otra organización, pero no avisaría.
     *
     * Si no se leyó organization_id se rechaza: no se puede saber de quién es el registro.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSaveQuery($query): Builder
    {
        $current = app(OrganizationContext::class)->id();

        if ($this->getRawOriginal('organization_id') !== $current || $this->getAttributes()['organization_id'] !== $current) {
            throw new CrossOrganizationAccess(static::class);
        }

        parent::setKeysForSaveQuery($query);

        return $query;
    }

    private function assignCurrentOrganization(): void
    {
        $current = app(OrganizationContext::class)->id();
        $this->organization_id ??= $current;

        if ($this->getAttributes()['organization_id'] !== $current) {
            throw new CrossOrganizationAccess(static::class);
        }
    }
}
