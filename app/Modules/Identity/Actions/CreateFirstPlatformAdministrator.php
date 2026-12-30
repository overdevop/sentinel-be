<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\AuditAction;
use App\Modules\Identity\Contracts\AuditActor;
use App\Modules\Identity\Contracts\AuditEvent;
use App\Modules\Identity\Contracts\AuditTrail;
use App\Modules\Identity\Models\PlatformAdministrator;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final readonly class CreateFirstPlatformAdministrator
{
    public function __construct(private AuditTrail $audit) {}

    /** Devuelve null si ya existe uno, también si está inactivo: en ese caso corresponde la recuperación. */
    public function __invoke(string $name, string $email, #[\SensitiveParameter] string $password): ?User
    {
        // Una ejecución cada vez: así, la segunda encuentra al administrador ya creado.
        return Cache::lock('create-first-platform-administrator', 60)->block(30, fn (): ?User => $this->create($name, $email, $password));
    }

    private function create(string $name, string $email, #[\SensitiveParameter] string $password): ?User
    {
        // Si el bloqueo anterior venciera, este impide igualmente crear dos: MariaDB cancela una de las transacciones.
        return DB::transaction(function () use ($name, $email, $password): ?User {
            if (PlatformAdministrator::query()->lockForUpdate()->first(['user_id']) !== null) {
                return null;
            }

            $user = new User(['name' => $name, 'email' => $email]);
            // El modelo guardaría tal cual una contraseña que ya tuviera forma de hash.
            $user->password = Hash::make($password);
            $user->save();
            (new PlatformAdministrator)->user()->associate($user)->save();
            $this->audit->record(new AuditEvent(AuditActor::console(), AuditAction::PlatformAdministratorCreated, null, $user->id));

            return $user;
        });
    }
}
