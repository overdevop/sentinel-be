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
        // Tabla ficticia para probar el aislamiento antes de que existan recursos reales.
        $app->afterResolving('migrator', fn (Migrator $migrator) => $migrator->path(__DIR__.'/Support/migrations'));

        return $app;
    }
}
