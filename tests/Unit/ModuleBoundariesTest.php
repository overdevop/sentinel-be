<?php

declare(strict_types=1);

use Tests\Support\ModuleBoundaries;

it('rechaza el uso de clases internas de otro módulo', function (string $code): void {
    expect(ModuleBoundaries::violations('Catalog', $code))->toBe(['App\Modules\Identity\Models\User']);
})->with([
    'importada' => '<?php use App\Modules\Identity\Models\User;',
    'con nombre completo' => '<?php new \App\Modules\Identity\Models\User();',
]);

it('permite contratos y clases del propio módulo', function (string $code): void {
    expect(ModuleBoundaries::violations('Catalog', $code))->toBe([]);
})->with([
    'contrato de otro módulo' => '<?php use App\Modules\Identity\Contracts\CurrentUser;',
    'mismo módulo' => '<?php use App\Modules\Catalog\Models\Repository;',
    'framework' => '<?php use Illuminate\Support\Str;',
]);

it('detecta agrupaciones de imports', function (): void {
    $code = '<?php use App\Modules\Identity\{Models\User, Contracts\CurrentUser};';

    expect(ModuleBoundaries::violations('Catalog', $code))->not->toBe([]);
});
