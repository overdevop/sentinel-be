<?php

declare(strict_types=1);

namespace App\Providers;

use Laravel\Horizon\HorizonServiceProvider as BaseServiceProvider;

/**
 * Horizon sin su panel web: solo procesa las colas. Su estado se consulta con "php artisan horizon:status".
 *
 * De forma predeterminada Laravel lo abre a cualquiera en el entorno local. Se publicará cuando existan
 * administradores de plataforma que puedan verlo.
 */
final class HorizonServiceProvider extends BaseServiceProvider
{
    public function register(): void
    {
        if ($this->usesRedis()) {
            parent::register();
        }
    }

    public function boot(): void
    {
        if ($this->usesRedis()) {
            parent::boot();
        }
    }

    /** Las pruebas sin servicios usan la cola "sync" y no tienen ninguna conexión a Redis. */
    private function usesRedis(): bool
    {
        return config('queue.default') === 'redis';
    }

    protected function registerRoutes(): void {}

    protected function registerResources(): void {}
}
