<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Modules\Identity\Models\Role;

/** Rol de quien hace la solicitud, leído de la base en cada una. En un job o un comando no existe. */
final class CurrentMembership
{
    private ?string $organizationId = null;

    private ?Role $role = null;

    public function set(string $organizationId, Role $role): void
    {
        $this->organizationId = $organizationId;
        $this->role = $role;
    }

    /** El rol solo vale en su organización. */
    public function roleIn(string $organizationId): ?Role
    {
        return $this->organizationId === $organizationId ? $this->role : null;
    }
}
