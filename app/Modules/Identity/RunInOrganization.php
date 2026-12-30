<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Modules\Identity\Contracts\OrganizationContext;
use App\Modules\Identity\Contracts\OrganizationJob;
use Closure;

/** Establece el contexto de cada OrganizationJob. Se aplica a todos: un job no puede olvidar incluirlo. */
final readonly class RunInOrganization
{
    public function __construct(private OrganizationContext $context) {}

    public function handle(object $job, Closure $next): mixed
    {
        return $job instanceof OrganizationJob
            ? $this->context->run($job->organizationId(), fn (): mixed => $next($job))
            : $next($job);
    }
}
