<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Foundation\Testing\RefreshDatabase as LaravelRefreshDatabase;
use Illuminate\Support\Facades\Artisan;

/**
 * Con MariaDB crea las tablas con la cuenta de migraciones y ejecuta las pruebas con la de la aplicación.
 *
 * Así, una operación sin permiso falla en las pruebas y no solo en el servidor.
 */
trait RefreshDatabase
{
    use LaravelRefreshDatabase {
        LaravelRefreshDatabase::migrateDatabases as private migrateWithoutPrivileges;
    }

    protected function migrateDatabases(): void
    {
        $this->migrateWithoutPrivileges();

        if (TestDatabaseGuard::usesMariaDb()) {
            self::assertSame(0, Artisan::call('sentinel:sync-database-privileges'), Artisan::output());
        }
    }

    /** @return array<string, mixed> */
    protected function migrateFreshUsing(): array
    {
        return TestDatabaseGuard::usesMariaDb() ? ['--database' => 'migrations'] : [];
    }
}
