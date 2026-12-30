<?php

declare(strict_types=1);

namespace App\Database;

use Illuminate\Database\SQLiteConnection as BaseConnection;

final class SqliteConnection extends BaseConnection
{
    use WithoutQueryValues;

    /** En SQLite, las comillas dobles delimitan nombres. */
    private const string LITERAL_QUOTES = "'";
}
