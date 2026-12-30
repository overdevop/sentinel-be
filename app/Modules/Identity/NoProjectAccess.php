<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Modules\Identity\Contracts\ProjectAccess;
use App\Modules\Identity\Contracts\SensitivePermission;

final class NoProjectAccess implements ProjectAccess
{
    public function isAssigned(string $projectId): bool
    {
        return false;
    }

    public function isGranted(SensitivePermission $permission, string $projectId): bool
    {
        return false;
    }
}
