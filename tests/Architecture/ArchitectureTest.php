<?php

declare(strict_types=1);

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

it('impide que un módulo use clases internas de otro', function (): void {
    expect(ModuleBoundaries::violationsIn(dirname(__DIR__, 2).'/app/Modules'))->toBe([]);
});

// Una excepción se añade aquí de forma explícita, con su prueba de aislamiento (docs/adr/0003).
it('impide omitir el filtro por organización', function (): void {
    expect(ScopeBypass::in(dirname(__DIR__, 2).'/app'))->toBe([
        // Solo ejecuta "select 1".
        'Console/Commands/CheckDependencies.php usa DB::select',
        // La propia protección.
        'Modules/Identity/Contracts/BelongsToOrganization.php usa getConnection',
        'Modules/Identity/Contracts/OrganizationBuilder.php usa fromQuery',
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
