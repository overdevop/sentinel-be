<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\AuditAction;
use App\Modules\Identity\Contracts\AuditActor;
use App\Modules\Identity\Contracts\AuditEvent;
use App\Modules\Identity\Contracts\AuditTrail;
use App\Modules\Identity\Models\PlatformAdministrator;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/** Recuperación del ADR 0004. Solo la usa el comando de consola: ninguna ruta debe ofrecerla. */
final readonly class RecoverPlatformAdministrator
{
    public const int MINUTES = 15;

    public function __construct(private ActivationTokens $tokens, private ChangeUserStatus $changeStatus, private AuditTrail $audit) {}

    /** Devuelve null si la cuenta no administra la plataforma. */
    public function __invoke(string $userId): ?ActivationLink
    {
        return DB::transaction(function () use ($userId): ?ActivationLink {
            // Se bloquea en el mismo orden que ChangeUserStatus, para que no se esperen entre sí.
            if (PlatformAdministrator::query()->lockForUpdate()->find($userId) === null) {
                return null;
            }

            $user = User::query()->lockForUpdate()->findOrFail($userId);

            // Sin contraseña no se puede entrar, y sus sesiones dejan de ser válidas.
            $user->password = null;
            $user->save();
            ($this->changeStatus)($user->id, Status::Active, AuditActor::console());
            $this->audit->record(new AuditEvent(AuditActor::console(), AuditAction::PlatformAdministratorRecovered, null, $user->id));

            return $this->tokens->issue($user, self::MINUTES);
        });
    }
}
