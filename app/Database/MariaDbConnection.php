<?php

declare(strict_types=1);

namespace App\Database;

use Illuminate\Database\MariaDbConnection as BaseConnection;

final class MariaDbConnection extends BaseConnection
{
    use WithoutQueryValues;
}
