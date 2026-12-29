<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

final class VerifyCredentials
{
    /** Devuelve la cuenta, o null sin indicar el motivo: no existe, está inactiva o la contraseña no coincide. */
    public function __invoke(string $email, #[\SensitiveParameter] string $password): ?User
    {
        $user = Auth::guard('web')->getProvider()->retrieveByCredentials(['email' => User::normalizeEmail($email)]);

        if (! $user instanceof User) {
            // Mismo trabajo que comprobar una contraseña, para que el tiempo de respuesta no revele qué cuentas existen.
            Hash::make($password);

            return null;
        }

        return Hash::check($password, $user->getAuthPassword()) ? $user : null;
    }
}
