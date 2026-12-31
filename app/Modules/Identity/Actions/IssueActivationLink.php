<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Http\Errors\ApiException;
use App\Http\Errors\ErrorCode;
use App\Modules\Identity\Contracts\AuditAction;
use App\Modules\Identity\Contracts\AuditActor;
use App\Modules\Identity\Contracts\AuditEvent;
use App\Modules\Identity\Contracts\AuditTrail;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Emite el enlace de alta de una cuenta que nunca se activó. No restablece contraseñas ni reemplaza una recuperación: esa
 * solo se hace desde la consola (docs/adr/0004).
 */
final readonly class IssueActivationLink
{
    public const int MINUTES = 24 * 60;

    public function __construct(private ActivationTokens $tokens, private AuditTrail $audit) {}

    public function __invoke(string $userId, AuditActor $actor): ActivationLink
    {
        return DB::transaction(function () use ($userId, $actor): ActivationLink {
            $user = User::query()->lockForUpdate()->find($userId) ?? throw new ApiException(ErrorCode::NotFound);

            // Durante una recuperación tampoco hay contraseña: por eso no basta con comprobarla.
            if ($user->activated_at !== null || $user->isPlatformAdministrator()) {
                throw new ApiException(ErrorCode::UserAlreadyActivated);
            }

            if ($user->status !== Status::Active) {
                throw new ApiException(ErrorCode::UserInactive);
            }

            $this->audit->record(new AuditEvent($actor, AuditAction::UserActivationIssued, null, $user->id));

            return $this->tokens->issue($user, self::MINUTES);
        });
    }
}
