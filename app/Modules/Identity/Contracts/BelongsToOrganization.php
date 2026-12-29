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
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope('organization', function (Builder $query): void {
            $query->where($query->qualifyColumn('organization_id'), app(OrganizationContext::class)->id());
        });

        static::creating(function (self $model): void {
            $model->organization_id ??= app(OrganizationContext::class)->id();
        });

        // Un modelo ya cargado se guarda sin aplicar el filtro: se comprueba aquí.
        static::saving(fn (self $model) => $model->ensureBelongsToCurrentOrganization());
        static::deleting(fn (self $model) => $model->ensureBelongsToCurrentOrganization());
    }

    /** Un modelo en cola se recarga sin el filtro. El job debe recibir su identificador y buscarlo. */
    public function getQueueableId(): never
    {
        throw new LogicException('Envía al job el identificador, no el modelo '.static::class.'.');
    }

    private function ensureBelongsToCurrentOrganization(): void
    {
        $current = app(OrganizationContext::class)->id();
        $owners = [$this->getAttributes()['organization_id'] ?? $current, $this->getOriginal('organization_id') ?? $current];

        if ($owners !== [$current, $current]) {
            throw new CrossOrganizationAccess(static::class);
        }
    }
}
