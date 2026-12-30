<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

/**
 * Política de contraseñas (docs/adr/0002): entre 15 y 128 caracteres, sin reglas de composición y sin las más comunes.
 *
 * La lista son las contraseñas de esa longitud entre las 100 000 más usadas según el NCSC, tomadas de
 * github.com/danielmiessler/SecLists (licencia MIT). Se guardan como SHA-256 de su forma en minúsculas, porque algunas
 * parecen nombres de personas.
 */
final class PasswordPolicy
{
    public const int MIN = 15;

    public const int MAX = 128;

    /** Motivo por el que no se admite, o null si es válida. Nunca incluye la contraseña. */
    public function problem(#[\SensitiveParameter] string $password): ?string
    {
        return match (true) {
            // Un salto de línea o un carácter de control no se puede escribir después en el formulario.
            preg_match('/^\P{C}*$/uD', $password) !== 1 => 'La contraseña contiene caracteres no admitidos o más de una línea.',
            mb_strlen($password) < self::MIN || mb_strlen($password) > self::MAX => sprintf('La contraseña debe tener entre %d y %d caracteres.', self::MIN, self::MAX),
            // El inicio de sesión la trata como vacía: la cuenta no podría entrar.
            preg_match('/\S/u', $password) !== 1 => 'La contraseña no puede tener solo espacios.',
            in_array(hash('sha256', mb_strtolower($password)), $this->common(), true) => 'La contraseña es demasiado común.',
            default => null,
        };
    }

    /** @return list<string> */
    private function common(): array
    {
        // Si falta la lista, falla: no se admite una contraseña sin comprobarla.
        return explode("\n", trim((string) file_get_contents(resource_path('common-passwords.sha256'))));
    }
}
