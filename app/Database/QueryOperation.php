<?php

declare(strict_types=1);

namespace App\Database;

/**
 * Lo único que se conserva de una consulta fallida.
 *
 * El SQL puede contener datos en cualquier lugar: textos, nombres dinámicos o una consulta mal construida. Por eso no
 * se limpia ni se guarda una huella, que permitiría adivinar valores cortos: se reemplaza por un elemento de esta lista.
 */
enum QueryOperation: string
{
    case Select = 'select';
    case Insert = 'insert';
    case Update = 'update';
    case Delete = 'delete';
    case Replace = 'replace';
    case Create = 'create';
    case Alter = 'alter';
    case Drop = 'drop';
    case Other = 'other';

    public static function fromSql(string $sql): self
    {
        preg_match('/\A\s*([a-z]{1,10})(?![a-z])/i', $sql, $match);

        return self::tryFrom(strtolower($match[1] ?? '')) ?? self::Other;
    }
}
