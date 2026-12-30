<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\get;

it('no publica el panel de Horizon', function (): void {
    $routes = array_filter(Route::getRoutes()->getRoutes(), fn (RegisteredRoute $route): bool => str_contains($route->uri(), 'horizon'));

    expect($routes)->toBe([]);
    get('/horizon')->assertNotFound();
    get('/horizon/api/stats')->assertNotFound();
});

it('comprueba la actividad del scheduler', function (): void {
    Cache::forget('scheduler-heartbeat');
    expect(Artisan::call('sentinel:scheduler-heartbeat', ['--check' => true]))->toBe(1);

    Artisan::call('sentinel:scheduler-heartbeat');

    expect(Artisan::call('sentinel:scheduler-heartbeat', ['--check' => true]))->toBe(0);
});

it('protege todas las tareas programadas contra una ejecución doble', function (): void {
    $events = app(Schedule::class)->events();

    expect($events)->not->toBeEmpty()
        ->and(array_filter($events, fn (Event $event): bool => ! $event->onOneServer))->toBe([]);
});
