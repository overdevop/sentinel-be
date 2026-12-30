<?php

declare(strict_types=1);

namespace App\Http\Errors;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

/**
 * Registra los errores de base de datos con lo necesario para localizarlos.
 *
 * La conexión ya quitó los valores de la consulta (App\Database\WithoutQueryValues).
 */
final class DatabaseErrorReporter
{
    public static function report(QueryException $exception): void
    {
        Log::error('Error de base de datos', [
            'connection' => $exception->getConnectionName(),
            'sqlState' => $exception->errorInfo[0] ?? null,
            'driverCode' => $exception->errorInfo[1] ?? null,
            'sql' => $exception->getSql(),
            'origin' => self::originOf($exception),
        ]);
    }

    /** Primer punto del código propio que llevó al error, sin contar la conexión que lo limpia. */
    private static function originOf(QueryException $exception): ?string
    {
        foreach ($exception->getTrace() as $frame) {
            $file = $frame['file'] ?? '';

            if ($file !== '' && ! str_contains($file, DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR) && ! str_starts_with($file, app_path('Database'))) {
                return str_replace(base_path().DIRECTORY_SEPARATOR, '', $file).':'.($frame['line'] ?? 0);
            }
        }

        return null;
    }
}
