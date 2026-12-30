<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * Acceso de una ruta. Toda ruta debe declarar uno; si no lo hace, responde 403.
 *
 * Cada opción incluye los middleware que necesita, para que no se pueda olvidar ninguno.
 */
final class Access
{
    public const string PUBLIC = 'public';

    public const string USER = 'user';

    public const string PLATFORM = 'platform';

    /** @return list<string> */
    public static function public(): array
    {
        return ['access:'.self::PUBLIC];
    }

    /**
     * Cualquier usuario con sesión, sin organización.
     *
     * @return list<string>
     */
    public static function user(): array
    {
        return ['auth', 'access:'.self::USER];
    }

    /** @return list<string> */
    public static function platformAdministrator(): array
    {
        return ['auth', 'access:'.self::PLATFORM];
    }

    /**
     * Usuario con el permiso en la organización activa.
     *
     * @return list<string>
     */
    public static function permission(Permission $permission): array
    {
        return ['auth', 'organization', 'access:'.$permission->value];
    }
}
