<?php

declare(strict_types=1);

namespace App\Database;

use Closure;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/**
 * Quita la consulta y sus valores de los errores en el momento de crearlos.
 *
 * Laravel los incluye en el mensaje, y MariaDB también ("Duplicate entry ..."). La excepción puede terminar en los
 * registros, en `failed_jobs` o en Redis, así que se limpia una sola vez, en su origen.
 *
 * Se conservan el tipo de excepción, los códigos y lo que Laravel necesita para reconectar o reintentar.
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
            // En una clave duplicada, el índice y las columnas no se copian: se extraen del mensaje, que incluye el valor.
            throw new $exception(
                $exception->getConnectionName(),
                QueryOperation::fromSql($query)->value,
                [],
                $this->withoutMessage($exception->getPrevious() ?? $exception),
                readWriteType: $exception->readWriteType,
            );
        }
    }

    private function withoutMessage(Throwable $error): SanitizedDriverException
    {
        // Laravel reconoce estos casos por el mensaje. Se usa uno fijo: el original puede contener datos.
        $reason = match (true) {
            $this->causedByLostConnection($error) => ': server has gone away',
            $this->causedByConcurrencyError($error) => ': Deadlock found when trying to get lock',
            default => '',
        };

        $info = $error instanceof PDOException ? $error->errorInfo : null;
        $sqlState = is_string($info[0] ?? null) ? $info[0] : null;
        $driverCode = is_int($info[1] ?? null) ? $info[1] : null;

        return new SanitizedDriverException($sqlState, $driverCode, $error->getCode(), $reason);
    }
}
