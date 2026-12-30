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

    private function describe(Throwable $error): PDOException
    {
        // Laravel reconoce por el mensaje si debe reconectar o reintentar. Se usa uno fijo: el original puede contener valores.
        $reason = match (true) {
            $this->causedByLostConnection($error) => ': server has gone away',
            $this->causedByConcurrencyError($error) => ': Deadlock found when trying to get lock',
            default => '',
        };

        $info = $error instanceof PDOException ? $error->errorInfo : null;
        $clean = new PDOException(sprintf('SQLSTATE[%s], código %s%s', $info[0] ?? 'HY000', $info[1] ?? 'desconocido', $reason));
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
        // Las comillas dobles delimitan nombres en SQLite, pero también admite textos entre ellas.
        $visible = (string) preg_replace('~[\'"#].*|/\*.*|--.*~s', '…', $sql, 1);

        return (string) preg_replace('/(?<![\w`])\d[\w.]*/', '?', $visible);
    }
}
