<?php

declare(strict_types=1);

namespace App\Database;

use PDOException;

/** Error de la base de datos sin su mensaje original, que puede contener datos. */
final class SanitizedDriverException extends PDOException
{
    public function __construct(?string $sqlState, ?int $driverCode, int|string $code, string $reason = '')
    {
        parent::__construct(sprintf('SQLSTATE[%s], código %s%s', $sqlState ?? 'HY000', $driverCode ?? 'desconocido', $reason));

        // PDO usa el estado SQL como código, y Laravel lo consulta para decidir si reintenta.
        $this->code = $code;
        $this->errorInfo = [$sqlState, $driverCode, null];
    }
}
