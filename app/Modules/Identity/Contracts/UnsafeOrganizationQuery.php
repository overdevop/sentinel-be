<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use LogicException;

/** Una consulta sobre datos de una organización no garantiza su aislamiento. No se ejecuta. Es un error de programación. */
final class UnsafeOrganizationQuery extends LogicException
{
    public static function unconfined(): self
    {
        return new self('La consulta no está limitada a la organización actual. Añade las condiciones antes de ejecutarla y no uses getQuery().');
    }

    public static function unsupported(string $method): self
    {
        return new self("{$method}() no permite comprobar la organización de cada registro.");
    }
}
