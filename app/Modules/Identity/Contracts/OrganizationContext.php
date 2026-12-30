<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use Closure;
use LogicException;

/**
 * Organización con la que trabaja la solicitud o el job actual (docs/adr/0003).
 *
 * Existe una instancia por solicitud o job. Se obtiene por inyección o con app().
 */
final class OrganizationContext
{
    private ?string $id = null;

    /** @throws MissingOrganizationContext si no hay organización: nunca se asume una */
    public function id(): string
    {
        return $this->id ?? throw new MissingOrganizationContext;
    }

    public function isDefined(): bool
    {
        return $this->id !== null;
    }

    /** Indica si hay una organización activa distinta de la indicada. */
    public function excludes(?string $organizationId): bool
    {
        return $this->id !== null && $this->id !== $organizationId;
    }

    /** Fija la organización de la solicitud. Solo debe llamarse después de comprobar el acceso. */
    public function enter(string $organizationId): void
    {
        if ($this->id !== null) {
            throw new LogicException('La organización de la solicitud ya está definida y no puede cambiar.');
        }

        $this->id = $organizationId;
    }

    /**
     * Ejecuta código fuera de una solicitud, por ejemplo un comando, con una organización explícita.
     * Al terminar restaura el contexto anterior, también si falla.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(string $organizationId, Closure $callback): mixed
    {
        $previous = $this->id;
        $this->id = $organizationId;

        try {
            return $callback();
        } finally {
            $this->id = $previous;
        }
    }
}
