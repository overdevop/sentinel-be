<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * Proyectos asignados a la membresía actual (docs/adr/0005).
 *
 * Mientras no existan proyectos se usa NoProjectAccess, que lo deniega todo.
 */
interface ProjectAccess
{
    public function isAssigned(string $projectId): bool;

    public function isGranted(SensitivePermission $permission, string $projectId): bool;
}
