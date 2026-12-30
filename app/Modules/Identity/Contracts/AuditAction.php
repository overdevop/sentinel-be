<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/** Acciones que se pueden auditar. Una acción nueva se añade aquí junto con el código que la registra. */
enum AuditAction: string
{
    case SessionStarted = 'session.started';
    case SessionEnded = 'session.ended';
    case SessionLoginFailed = 'session.login_failed';
    case PlatformAdministratorCreated = 'platform_administrator.created';

    /** Tipo de entidad sobre la que se actúa. */
    public function entity(): AuditEntity
    {
        return match ($this) {
            self::SessionStarted, self::SessionEnded, self::SessionLoginFailed,
            self::PlatformAdministratorCreated => AuditEntity::User,
        };
    }
}
