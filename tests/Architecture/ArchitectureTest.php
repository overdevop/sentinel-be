<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;
use Tests\Support\ModuleBoundaries;
use Tests\Support\ScopeBypass;

it('usa tipos estrictos en todo el código', function (): void {
    expect(['App'])->toUseStrictTypes();
});

it('no deja funciones de depuración', function (): void {
    expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die', 'exit'])->not->toBeUsed();
});

it('usa env() solo en la configuración', function (): void {
    expect(['env'])->not->toBeUsedIn('App');
});

it('escribe la auditoría en un solo lugar', function (): void {
    $files = Finder::create()->files()->name('*.php')->in(dirname(__DIR__, 2).'/app')->contains('audit_entries');

    expect(array_values(array_map(fn (SplFileInfo $file): string => $file->getFilename(), iterator_to_array($files))))
        ->toBe(['DatabaseAuditTrail.php']);
});

it('cambia el estado de una cuenta en un solo lugar', function (): void {
    $files = Finder::create()->files()->name('*.php')->in(dirname(__DIR__, 2).'/app')
        ->contains('/->status\s*=[^=>]|[\'"]status[\'"]\s*=>\s*Status::(?!class)/');

    // Los modelos solo definen el estado inicial.
    expect(array_values(array_map(fn (SplFileInfo $file): string => $file->getFilename(), iterator_to_array($files))))
        ->toEqualCanonicalizing(['ChangeUserStatus.php', 'Membership.php', 'Organization.php', 'User.php']);
});

it('no ofrece la recuperación fuera de la consola', function (): void {
    $files = Finder::create()->files()->name('*.php')->in([dirname(__DIR__, 2).'/app', dirname(__DIR__, 2).'/routes'])->contains('RecoverPlatformAdministrator');

    expect(array_values(array_map(fn (SplFileInfo $file): string => $file->getRelativePathname(), iterator_to_array($files))))->toEqualCanonicalizing([
        'Modules/Identity/Actions/RecoverPlatformAdministrator.php',
        'Modules/Identity/Console/RecoverPlatformAdministrator.php',
        'Modules/Identity/IdentityServiceProvider.php',
    ]);
});

it('impide que un módulo use clases internas de otro', function (): void {
    expect(ModuleBoundaries::violationsIn(dirname(__DIR__, 2).'/app/Modules'))->toBe([]);
});

// Una excepción se añade aquí de forma explícita, con su prueba de aislamiento (docs/adr/0003).
it('impide omitir el filtro por organización', function (): void {
    expect(ScopeBypass::in(dirname(__DIR__, 2).'/app'))->toBe([
        // Solo ejecuta "select 1".
        'Console/Commands/CheckDependencies.php usa DB::select',
        // Ajusta los permisos de la cuenta de la aplicación. No lee datos (DatabasePrivilegesTest).
        'Console/Commands/SyncDatabasePrivileges.php usa DB::connection',
        'Console/Commands/SyncDatabasePrivileges.php usa DB::build',
        'Console/Commands/SyncDatabasePrivileges.php usa DB::getDefaultConnection',
        // La propia protección.
        'Modules/Identity/Contracts/BelongsToOrganization.php usa getConnection',
        'Modules/Identity/Contracts/OrganizationBuilder.php usa fromQuery',
        // La auditoría solo añade filas, y rechaza las de otra organización (AuditTrailTest).
        'Modules/Identity/DatabaseAuditTrail.php usa DB::table',
        // Lee un enum, no una tabla.
        'Modules/Identity/Http/AuthorizeAccess.php usa from',
    ])
        ->and(ScopeBypass::methods('<?php Nota::query()->withoutGlobalScopes()->get(); $nota->saveQuietly();'))
        ->toBe(['withoutGlobalScopes', 'saveQuietly'])
        ->and(ScopeBypass::methods("<?php DB::transaction(fn () => DB::table('notas')->get()); ['id' => ['exists:notas,id', Rule::unique('notas')]];"))
        ->toBe(['DB::table', 'la regla exists', 'Rule::unique'])
        ->and(ScopeBypass::methods('<?php User::query()->join("notas", "a", "b")->whereRaw("1 = 1"); $query->from("notas"); Estado::tryFrom("activo");'))
        ->toBe(['join', 'whereRaw', 'from'])
        ->and(ScopeBypass::methods('<?php User::crossJoin("notas")->get(); Nota::selectRaw("1"); User::from("notas"); $this->from = "notas";'))
        ->toBe(['crossJoin', 'selectRaw', 'from']);
});
