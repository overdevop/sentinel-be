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
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Cambia los datos y el estado de una cuenta. Se aplica todo o nada. */
final readonly class UpdateUser
{
    public function __construct(private ChangeUserStatus $changeStatus, private ActivationTokens $tokens, private AuditTrail $audit) {}

    /**
     * @param  array{name?: string, email?: string, status?: string}  $changes  Ya validados
     *
     * @throws ApiException si la cuenta no existe o es el último administrador de plataforma
     * @throws ValidationException si el correo ya está en uso
     */
    public function __invoke(string $userId, array $changes, AuditActor $actor): User
    {
        return DB::transaction(function () use ($userId, $changes, $actor): User {
            // Va primero: bloquea a los administradores antes que la cuenta, en el mismo orden que las demás operaciones.
            $status = Status::tryFrom($changes['status'] ?? '');

            if ($status !== null) {
                ($this->changeStatus)($userId, $status, $actor);
            }

            $user = User::query()->lockForUpdate()->find($userId) ?? throw new ApiException(ErrorCode::NotFound);
            $user->fill(array_intersect_key($changes, ['name' => true, 'email' => true]));
            $changed = array_keys($user->getDirty());

            if ($changed === []) {
                return $user;
            }

            try {
                $user->save();
            } catch (UniqueConstraintViolationException) {
                throw CreateUser::emailTaken();
            }

            // El enlace pendiente se entregó a la dirección anterior: quizá a otra persona.
            if (in_array('email', $changed, true)) {
                $this->tokens->revoke($user);
            }

            // Solo se registra qué cambió: los valores son datos personales.
            foreach ($changed as $field) {
                $this->audit->record(new AuditEvent($actor, AuditAction::UserUpdated, null, $user->id, [AuditField::Field->value => $field]));
            }

            return $user->refresh();
        });
    }
}
