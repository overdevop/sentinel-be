<?php

declare(strict_types=1);

namespace App\Http\Responses;

use DateTimeInterface;

/** Vigencia de los datos sincronizados desde un proveedor. Una fecha desconocida es null. */
final readonly class Freshness
{
    public function __construct(
        public FreshnessState $state,
        public ?DateTimeInterface $lastSuccessfulSyncAt = null,
        public ?DateTimeInterface $observedAt = null,
    ) {}
}
