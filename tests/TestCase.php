<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\TestApplication;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = TestApplication::create();
        $app->make(Kernel::class)->bootstrap();
        // Argon2id con un coste mínimo: las pruebas inician sesión muchas veces.
        $app->make('config')->set('hashing.argon', ['memory' => 1024, 'time' => 1, 'threads' => 1, 'verify' => true]);
        // Tabla ficticia para probar el aislamiento antes de que existan recursos reales.
        $app->afterResolving('migrator', fn (Migrator $migrator) => $migrator->path(__DIR__.'/Support/migrations'));

        $app->make('config')->set('database.privileges.organization_notes', ['SELECT', 'INSERT', 'UPDATE', 'DELETE']);

        return $app;
    }
}
