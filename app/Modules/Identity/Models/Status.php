<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

/** Estado de un usuario, una organización o una membresía. Cada uno cambia por separado. */
enum Status: string
{
    case Active = 'active';
    case Inactive = 'inactive';
}
