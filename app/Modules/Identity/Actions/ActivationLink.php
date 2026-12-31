<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use Carbon\CarbonImmutable;

/** Enlace recién emitido. Se muestra una sola vez: no lo registres ni lo guardes. */
final readonly class ActivationLink
{
    public function __construct(#[\SensitiveParameter] public string $url, public CarbonImmutable $expiresAt) {}
}
