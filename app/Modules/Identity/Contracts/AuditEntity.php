<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/** Tipos de entidad que se pueden auditar. */
enum AuditEntity: string
{
    case User = 'user';
}
