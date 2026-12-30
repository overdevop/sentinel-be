<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use Illuminate\Support\Str;
use InvalidArgumentException;

/** Quién realizó una acción. Siempre se indica: nunca se deduce del entorno. */
final readonly class AuditActor
{
    private function __construct(public string $type, public ?string $id = null) {}

    public static function user(string $id): self
    {
        return Str::isUlid($id) ? new self('user', $id) : throw new InvalidArgumentException('El actor no es válido.');
    }

    /** Alguien sin identificar, por ejemplo en un inicio de sesión fallido. */
    public static function anonymous(): self
    {
        return new self('anonymous');
    }

    /** Una persona con acceso al servidor que ejecuta un comando. */
    public static function console(): self
    {
        return new self('console');
    }

    /** Un proceso automático, sin una persona detrás. */
    public static function system(): self
    {
        return new self('system');
    }
}
