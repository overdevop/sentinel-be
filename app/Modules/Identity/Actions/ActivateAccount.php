<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\AuditAction;
use App\Modules\Identity\Contracts\AuditActor;
use App\Modules\Identity\Contracts\AuditEvent;
use App\Modules\Identity\Contracts\AuditTrail;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final readonly class ActivateAccount
{
    public function __construct(private ActivationTokens $tokens, private AuditTrail $audit) {}

    /** Define la contraseña, ya validada. Devuelve false sin indicar el motivo si el token no sirve. */
    public function __invoke(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $password): bool
    {
        $userId = $this->tokens->owner($token);

        if ($userId === null) {
            return false;
        }

        // Es lento a propósito: se calcula antes de bloquear la cuenta.
        $hash = Hash::make($password);

        return DB::transaction(function () use ($userId, $token, $hash): bool {
            $user = User::query()->lockForUpdate()->findOrFail($userId);

            if ($user->status !== Status::Active || ! $this->tokens->consume($user, $token)) {
                return false;
            }

            $user->password = $hash;
            $user->save();
            $this->audit->record(new AuditEvent(AuditActor::user($user->id), AuditAction::UserActivated, null, $user->id));

            return true;
        });
    }
}
