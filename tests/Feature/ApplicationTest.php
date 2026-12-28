<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

it('responde en JSON cuando la ruta no existe', function (string $path): void {
    get($path)->assertNotFound()->assertHeader('Content-Type', 'application/json');
})->with(['/', '/api/v1/no-existe']);

it('usa UTC y fechas inmutables', function (): void {
    expect(config('app.timezone'))->toBe('UTC')
        ->and(now())->toBeInstanceOf(CarbonImmutable::class);
});

it('protege la cookie de sesión de forma predeterminada', function (): void {
    expect(config('session.secure'))->toBeTrue()
        ->and(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('lax');
});

it('ejecuta las migraciones desde cero', function (): void {
    expect(Schema::hasTable('failed_jobs'))->toBeTrue();
});
