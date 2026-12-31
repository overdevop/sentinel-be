<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\Support\RefreshDatabase;

uses(RefreshDatabase::class);

it('declara los permisos de cada tabla', function (): void {
    $tables = array_filter(array_column(Schema::getTables(), 'name'), fn (string $table): bool => ! str_starts_with($table, 'sqlite_'));

    expect(array_keys(config()->array('database.privileges')))->toEqualCanonicalizing($tables);
})->group('sqlite');

it('solo permite leer y añadir en la auditoría', function (): void {
    expect(config('database.privileges.audit_entries'))->toBe(['SELECT', 'INSERT']);
});

it('no ajusta los permisos si la base no es MariaDB', function (): void {
    config()->set('database.connections.migrations', config('database.connections.sqlite'));

    expect(Artisan::call('sentinel:sync-database-privileges'))->toBe(1);
})->group('sqlite');
