<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use LogicException;

/** Se intentó modificar un registro de otra organización. Es un error de programación. */
final class CrossOrganizationAccess extends LogicException
{
    public function __construct(string $model)
    {
        parent::__construct("El registro de {$model} no pertenece a la organización actual.");
    }
}
