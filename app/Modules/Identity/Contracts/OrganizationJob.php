<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * Job que trabaja con una organización. Su contexto se establece al ejecutar handle() y se limpia al terminar.
 *
 * El método failed() se ejecuta sin contexto: si lo necesita, debe usar OrganizationContext::run().
 */
interface OrganizationJob
{
    public function organizationId(): string;
}
