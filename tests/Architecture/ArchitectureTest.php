<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;
use Tests\Support\ModuleBoundaries;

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

it('impide que un módulo use clases internas de otro', function (): void {
    expect(ModuleBoundaries::violationsIn(dirname(__DIR__, 2).'/app/Modules'))->toBe([]);
});
