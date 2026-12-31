<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\AuditAction;
use App\Modules\Identity\Contracts\AuditActor;
use App\Modules\Identity\Contracts\AuditEvent;
use App\Modules\Identity\Contracts\AuditTrail;
use App\Modules\Identity\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Crea una cuenta sin contraseña y emite el enlace con el que la persona la define. */
final readonly class CreateUser
{
    public function __construct(private IssueActivationLink $issueLink, private AuditTrail $audit) {}

    /**
     * @return array{User, ActivationLink}
     *
     * @throws ValidationException si el correo ya está en uso
     */
    public function __invoke(string $name, string $email, AuditActor $actor): array
    {
        return DB::transaction(function () use ($name, $email, $actor): array {
            $user = new User(['name' => $name, 'email' => $email]);

            try {
                $user->save();
            } catch (UniqueConstraintViolationException) {
                throw self::emailTaken();
            }

            $this->audit->record(new AuditEvent($actor, AuditAction::UserCreated, null, $user->id));

            return [$user->refresh(), ($this->issueLink)($user->id, $actor)];
        });
    }

    /** La base decide si el correo se repite: comprobarlo antes no sirve si llegan dos solicitudes a la vez. */
    public static function emailTaken(): ValidationException
    {
        return ValidationException::withMessages(['email' => 'Ya existe una cuenta con ese correo.']);
    }
}
