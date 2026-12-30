<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use LogicException;

/** Se intentó usar datos de una organización sin indicar cuál. Es un error de programación. */
final class MissingOrganizationContext extends LogicException
{
    public function __construct()
    {
        parent::__construct('Falta la organización: usa el middleware "organization", un job OrganizationJob u OrganizationContext::run().');
    }
}
