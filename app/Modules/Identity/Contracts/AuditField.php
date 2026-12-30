<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use Illuminate\Support\Str;

/**
 * Metadatos que admite la auditoría. Lo que no está aquí se rechaza.
 *
 * Solo hay identificadores y códigos propios. No añadas texto libre: podría contener datos personales o secretos.
 */
enum AuditField: string
{
    case Permission = 'permission';
    case PreviousRole = 'previousRole';
    case ProjectId = 'projectId';
    case Role = 'role';
    case Status = 'status';
    case UserId = 'userId';

    public function accepts(string $value): bool
    {
        return match ($this) {
            self::ProjectId, self::UserId => Str::isUlid($value),
            // Sin mayúsculas ni dígitos, que sí tienen los tokens y los hashes.
            self::Permission, self::PreviousRole, self::Role, self::Status => preg_match('/\A[a-z][a-z_:]{0,39}\z/', $value) === 1,
        };
    }
}
