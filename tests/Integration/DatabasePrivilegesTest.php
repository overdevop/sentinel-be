<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\AuditAction;
use App\Modules\Identity\Contracts\AuditActor;
use App\Modules\Identity\Contracts\AuditEvent;
use App\Modules\Identity\Contracts\AuditTrail;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Código SQLSTATE del error, o null si la operación se permite.
 *
 * @param  literal-string  $sql
 */
function sqlStateOf(string $sql, ?string $connection = null): ?string
{
    try {
        DB::connection($connection)->unprepared($sql);
    } catch (QueryException $exception) {
        return (string) $exception->getCode();
    }

    return null;
}

function syncPrivileges(): int
{
    return Artisan::call('sentinel:sync-database-privileges');
}

it('la aplicación no puede alterar la base ni la auditoría', function (string $sql): void {
    app(AuditTrail::class)->record(new AuditEvent(AuditActor::system(), AuditAction::SessionEnded, null, null));

    // 42000 es la falta de permiso. Los triggers responden 45000.
    expect(sqlStateOf($sql))->toBe('42000')
        ->and(DB::table('audit_entries')->count())->toBe(1);
})->with([
    'vaciar la auditoría' => ['truncate table audit_entries'],
    'eliminar la auditoría' => ['drop table audit_entries'],
    'alterar la auditoría' => ['alter table audit_entries add otra int'],
    'renombrar la auditoría' => ['rename table audit_entries to otra'],
    'reemplazar la auditoría' => ['create or replace table audit_entries (id int)'],
    'modificar un registro' => ["update audit_entries set action = 'otra.accion'"],
    'eliminar un registro' => ['delete from audit_entries'],
    'sobrescribir un registro' => ['replace into audit_entries select * from audit_entries'],
    'modificar al insertar' => ["insert into audit_entries select * from audit_entries on duplicate key update action = 'otra.accion'"],
    'eliminar un trigger' => ['drop trigger audit_entries_reject_delete'],
    'crear un trigger' => ['create trigger otro before insert on audit_entries for each row set new.action = null'],
    'crear una tabla' => ['create table otra (id int)'],
    'crear una vista' => ['create view otra as select * from audit_entries'],
    'crear un índice' => ['create index otro on users (name)'],
    'vaciar otra tabla' => ['truncate table users'],
    'eliminar un usuario' => ['delete from users'],
    'alterar las migraciones aplicadas' => ['delete from migrations'],
    'concederse permisos' => ['grant delete on audit_entries to current_user()'],
    'crear una cuenta' => ["create user otra identified by 'ficticia'"],
    'crear una base' => ['create database otra'],
]);

it('los triggers protegen la auditoría también de la cuenta de migraciones', function (string $sql): void {
    $migrations = DB::connection('migrations');
    $migrations->beginTransaction();

    try {
        $migrations->table('audit_entries')->insert([
            'id' => str_repeat('0', 26), 'actor_type' => 'system', 'action' => 'session.ended', 'entity_type' => 'user',
            'metadata' => '{}', 'correlation_id' => str_repeat('0', 26), 'occurred_at' => now(),
        ]);

        expect(sqlStateOf($sql, 'migrations'))->toBe('45000');
    } finally {
        $migrations->rollBack();
    }
})->with(["update audit_entries set action = 'otra.accion'", 'delete from audit_entries']);

it('retira un permiso que no está declarado', function (): void {
    DB::connection('migrations')->unprepared("grant delete, alter on users to 'sentinel_testing'@'%'");
    expect(sqlStateOf('delete from users'))->toBeNull()
        ->and(syncPrivileges())->toBe(0)
        ->and(sqlStateOf('delete from users'))->toBe('42000');
});

it('no concede acceso a una tabla sin permisos declarados', function (): void {
    $migrations = DB::connection('migrations');
    $migrations->unprepared('create table sin_declarar (id int)');

    try {
        expect(syncPrivileges())->toBe(1)
            ->and(Artisan::output())->toContain('sin_declarar')
            ->and(sqlStateOf('select * from sin_declarar'))->toBe('42000');
    } finally {
        $migrations->unprepared('drop table sin_declarar');
    }
});

it('falla si la aplicación conserva permisos sobre toda la base', function (): void {
    $migrations = DB::connection('migrations');
    $migrations->unprepared("grant drop on `sentinel\\_testing`.* to 'sentinel_testing'@'%'");

    try {
        expect(syncPrivileges())->toBe(1)->and(Artisan::output())->toContain('tiene otros permisos');
    } finally {
        $migrations->unprepared("revoke drop on `sentinel\\_testing`.* from 'sentinel_testing'@'%'");
    }

    expect(syncPrivileges())->toBe(0);
});
