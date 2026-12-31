<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\AuditAction;
use App\Modules\Identity\Contracts\AuditActor;
use App\Modules\Identity\Contracts\AuditEvent;
use App\Modules\Identity\Contracts\AuditField;
use App\Modules\Identity\Contracts\AuditTrail;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Única operación que cambia el estado de una cuenta, también desde la consola. Una prueba de arquitectura lo comprueba.
 *
 * La base de datos termina las sesiones anteriores en cada cambio.
 */
final readonly class ChangeUserStatus
{
    public function __construct(private ActivationTokens $tokens, private AuditTrail $audit) {}

    /** Devuelve la cuenta actualizada, o null si no existe. No audita si ya tenía ese estado. */
    public function __invoke(string $userId, Status $status, AuditActor $actor): ?User
    {
        return DB::transaction(function () use ($userId, $status, $actor): ?User {
            $user = User::query()->lockForUpdate()->find($userId);

            if ($user === null || $user->status === $status) {
                return $user;
            }

            $user->status = $status;
            $user->save();

            if ($status === Status::Inactive) {
                // Un enlace pendiente no debe servir si la cuenta se reactiva después.
                $this->tokens->revoke($user);
            }

            $this->audit->record(new AuditEvent($actor, AuditAction::UserStatusChanged, null, $user->id, [AuditField::Status->value => $status->value]));

            return $user->refresh();
        });
    }
}
