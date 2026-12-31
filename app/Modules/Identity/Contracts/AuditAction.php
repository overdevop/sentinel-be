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
    case PlatformAdministratorRecovered = 'platform_administrator.recovered';
    case UserCreated = 'user.created';
    case UserUpdated = 'user.updated';
    case UserActivationIssued = 'user.activation_issued';
    case UserActivated = 'user.activated';
    case UserStatusChanged = 'user.status_changed';

    /** Tipo de entidad sobre la que se actúa. */
    public function entity(): AuditEntity
    {
        return match ($this) {
            self::SessionStarted, self::SessionEnded, self::SessionLoginFailed,
            self::PlatformAdministratorCreated, self::PlatformAdministratorRecovered,
            self::UserCreated, self::UserUpdated, self::UserActivationIssued, self::UserActivated, self::UserStatusChanged => AuditEntity::User,
        };
    }
}
