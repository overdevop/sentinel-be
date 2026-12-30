<?php

declare(strict_types=1);

namespace App\Database;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use PDOException;
use Throwable;

/**
 * Quita los valores de los errores de consulta en el momento de crearlos.
 *
 * Laravel los incluye en el mensaje, y MariaDB también ("Duplicate entry ..."). La excepción puede terminar en los
 * registros, en `failed_jobs` o en Redis, así que se limpia una sola vez, en su origen.
 */
trait WithoutQueryValues
{
    /**
     * @param  string  $query
     * @param  array<array-key, mixed>  $bindings
     */
    protected function runQueryCallback($query, $bindings, Closure $callback): mixed
    {
        try {
            return parent::runQueryCallback($query, $bindings, $callback);
        } catch (QueryException $exception) {
            throw $this->withoutValues($exception);
        }
    }

    private function withoutValues(QueryException $exception): QueryException
    {
        $clean = new $exception(
            $exception->getConnectionName(),
            self::withoutLiterals($exception->getSql()),
            [],
            $this->describe($exception->getPrevious() ?? $exception),
            readWriteType: $exception->readWriteType,
        );

        if ($exception instanceof UniqueConstraintViolationException
            && $clean instanceof UniqueConstraintViolationException) {
            $clean->setIndex($exception->index)->setColumns($exception->columns);
        }

        return $clean;
    }

    private function describe(Throwable $error): Throwable
    {
        // Laravel lee estos mensajes para reconectar o reintentar. Describen el servidor, no los datos.
        if ($this->causedByLostConnection($error) || $this->causedByConcurrencyError($error)) {
            return $error;
        }

        $info = $error instanceof PDOException ? $error->errorInfo : null;
        $clean = new PDOException(sprintf('SQLSTATE[%s], código %s', $info[0] ?? 'HY000', $info[1] ?? 'desconocido'));
        $clean->errorInfo = [$info[0] ?? null, $info[1] ?? null, null];

        return $clean;
    }

    /**
     * Conserva la consulta hasta el primer texto o comentario, y sin números.
     *
     * No se intenta interpretar el resto: una comilla sin cerrar o escapada podría dejar pasar un valor.
     */
    private static function withoutLiterals(string $sql): string
    {
        $end = strcspn($sql, self::LITERAL_QUOTES.'#');

        foreach (['/*', '--'] as $comment) {
            $end = min($end, strpos($sql, $comment) ?: $end);
        }

        $visible = (string) preg_replace('/(?<![\w`"])\d[\w.]*/', '?', substr($sql, 0, $end));

        return $end < strlen($sql) ? $visible.'…' : $visible;
    }
}
