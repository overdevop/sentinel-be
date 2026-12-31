<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Http\Errors\ApiException;
use App\Http\Errors\ErrorCode;
use App\Modules\Identity\Contracts\AuditAction;
use App\Modules\Identity\Contracts\AuditActor;
use App\Modules\Identity\Contracts\AuditEvent;
use App\Modules\Identity\Contracts\AuditField;
use App\Modules\Identity\Contracts\AuditTrail;
use App\Modules\Identity\Models\PlatformAdministrator;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Única operación que cambia el estado de una cuenta, también desde la consola. Una prueba de arquitectura lo comprueba.
 *
 * La base de datos termina las sesiones anteriores en cada cambio.
 */
final readonly class ChangeUserStatus
{
    public function __construct(private ActivationTokens $tokens, private AuditTrail $audit) {}

    /**
     * Devuelve la cuenta actualizada, o null si no existe. No audita si ya tenía ese estado.
     *
     * @throws ApiException si dejaría la plataforma sin un administrador que pueda entrar
     */
    public function __invoke(string $userId, Status $status, AuditActor $actor): ?User
    {
        return DB::transaction(function () use ($userId, $status, $actor): ?User {
            // Una desactivación cada vez: dos simultáneas podrían dejar la plataforma sin administradores.
            if ($status === Status::Inactive) {
                PlatformAdministrator::query()->lockForUpdate()->get(['user_id']);
            }

            $user = User::query()->lockForUpdate()->find($userId);

            if ($user === null || $user->status === $status) {
                return $user;
            }

            if ($status === Status::Inactive && $user->isPlatformAdministrator() && ! $this->anotherAdministratorCanEnter($user)) {
                throw new ApiException(ErrorCode::LastPlatformAdmin);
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

    /** Quien no ha definido su contraseña todavía no puede administrar la plataforma. */
    private function anotherAdministratorCanEnter(User $user): bool
    {
        return PlatformAdministrator::query()
            ->whereKeyNot($user->id)
            ->whereHas('user', fn (Builder $query) => $query->where('status', Status::Active)->whereNotNull('password'))
            ->exists();
    }
}
