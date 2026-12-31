<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\Status;
use Illuminate\Support\Str;

/**
 * Metadatos que admite la auditoría. Lo que no está aquí se rechaza.
 *
 * Cada valor es un identificador o pertenece a una lista cerrada. No aceptes un valor solo por su forma: una contraseña
 * puede tener la misma que un código.
 */
enum AuditField: string
{
    case Field = 'field';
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
            self::Status => Status::tryFrom($value) !== null,
            self::PreviousRole, self::Role => Role::tryFrom($value) !== null,
            // Datos de una cuenta que se pueden editar.
            self::Field => in_array($value, ['name', 'email'], true),
            // Permisos que se conceden por proyecto, del ADR 0005. Los demás dependen del rol.
            self::Permission => SensitivePermission::tryFrom($value) !== null,
        };
    }
}
