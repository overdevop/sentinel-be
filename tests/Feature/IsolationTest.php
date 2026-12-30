<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\Permission;
use App\Modules\Identity\Http\DenyUndeclaredAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

/**
 * Endpoints con datos de una organización. Añade aquí cada uno nuevo: la guía está en tests/README.md.
 *
 * @return array<string, Closure(): list<string>> método y ruta => problemas que encuentra IsolationProbe
 */
function isolatedEndpoints(): array
{
    return [];
}

/** @return list<string> */
function organizationRoutes(): array
{
    $routes = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (Permission::tryFrom((string) app(DenyUndeclaredAccess::class)->accessOf($route)) !== null) {
            $routes[] = $route->methods()[0].' /'.$route->uri();
        }
    }

    return $routes;
}

it('incluye todo endpoint con datos de una organización', function (): void {
    expect(organizationRoutes())->toEqualCanonicalizing(array_keys(isolatedEndpoints()));
});

it('no encuentra problemas de aislamiento', function (): void {
    $problems = array_filter(array_map(fn (Closure $probe): array => $probe(), isolatedEndpoints()));

    expect($problems)->toBe([]);
});

it('reconoce una ruta nueva con datos de una organización', function (): void {
    Route::middleware(['api', ...Access::permission(Permission::CatalogRead)])->get('/api/v1/nueva/{id}', fn () => []);

    expect(organizationRoutes())->toContain('GET /api/v1/nueva/{id}');
});
