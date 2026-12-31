<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * Deja a la cuenta de la aplicación exactamente con los permisos de config('database.privileges').
 *
 * Los concede la cuenta de migraciones. Se ejecuta después de cada migración, y falla si la aplicación
 * conserva cualquier otro permiso.
 */
#[Signature('sentinel:sync-database-privileges')]
#[Description('Concede a la aplicación los permisos mínimos en cada tabla')]
final class SyncDatabasePrivileges extends Command
{
    public function handle(): int
    {
        $migrations = DB::connection('migrations');
        // Sin elegir la base: hasta recibir su primer permiso, la aplicación no puede entrar en ella.
        /** @var Connection $application */
        $application = DB::build([...config()->array('database.connections.'.DB::getDefaultConnection()), 'database' => '']);

        if ($application->getDriverName() !== 'mariadb') {
            $this->error('Los permisos por tabla solo se aplican con MariaDB.');

            return self::FAILURE;
        }

        $schema = $migrations->getDatabaseName();
        /** @var array<string, list<string>> $declared */
        $declared = config()->array('database.privileges');
        $tables = array_column($migrations->getSchemaBuilder()->getTables($schema), 'name');
        $undeclared = array_diff($tables, array_keys($declared));

        if ($undeclared !== []) {
            $this->error('Declara en config/database.php los permisos de: '.implode(', ', $undeclared).'.');

            return self::FAILURE;
        }

        $expected = array_intersect_key($declared, array_flip($tables));
        $current = $this->granted($application, $schema);
        $account = $this->account($application);
        $grammar = $migrations->getQueryGrammar();

        // MariaDB conserva los permisos de las tablas eliminadas: también se retiran.
        foreach (array_keys($expected + $current) as $table) {
            foreach (['REVOKE' => 'FROM', 'GRANT' => 'TO'] as $operation => $preposition) {
                [$from, $without] = $operation === 'GRANT' ? [$expected, $current] : [$current, $expected];
                $privileges = array_diff($from[$table] ?? [], $without[$table] ?? []);

                if ($privileges !== []) {
                    $migrations->statement($operation.' '.implode(', ', $privileges)." ON {$grammar->wrapTable($table)} {$preposition} {$account}");
                }
            }
        }

        if (! $this->isExactly($application, $schema, $expected)) {
            $this->error('La cuenta de la aplicación tiene otros permisos. Consulta docs/guides/database.md.');

            return self::FAILURE;
        }

        $this->info('La aplicación tiene solo los permisos declarados.');

        return self::SUCCESS;
    }

    /** @return array<string, list<string>> permisos de la cuenta conectada en cada tabla */
    private function granted(Connection $connection, string $schema): array
    {
        $granted = [];

        foreach ($connection->select('select table_name as name, privilege_type as privilege from information_schema.table_privileges where table_schema = ?', [$schema]) as $row) {
            /** @var object{name: string, privilege: string} $row */
            $granted[$row->name][] = $row->privilege;
        }

        return $granted;
    }

    /** @param  array<string, list<string>>  $expected */
    private function isExactly(Connection $connection, string $schema, array $expected): bool
    {
        $granted = $this->granted($connection, $schema);
        // Una línea por tabla, más la que permite conectarse. Cualquier otra es un permiso global, de base, de rol o de columna.
        $lines = array_map(fn (object $row): string => implode('', array_map(strval(...), array_values((array) $row))), $connection->select('show grants'));
        $extra = array_filter($lines, fn (string $line): bool => ! str_starts_with($line, 'GRANT USAGE ON *.* '));
        $order = function (array $privileges): array {
            sort($privileges);

            return $privileges;
        };
        ksort($granted);
        ksort($expected);

        return array_map($order, $granted) === array_map($order, $expected)
            && count($extra) === count($expected)
            && array_filter($lines, fn (string $line): bool => str_contains($line, 'WITH GRANT OPTION')) === [];
    }

    private function account(Connection $connection): string
    {
        /** @var string $account */
        $account = $connection->scalar('select current_user()');
        [$user, $host] = explode('@', $account, 2) + [1 => '%'];

        return $connection->getPdo()->quote($user).'@'.$connection->getPdo()->quote($host);
    }
}
