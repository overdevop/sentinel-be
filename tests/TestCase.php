<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\TestDatabaseGuard;

abstract class TestCase extends BaseTestCase
{
    /** Las pruebas no leen el archivo .env, para no depender de él ni tocar su base de datos. */
    public function createApplication(): Application
    {
        /** @var Application $app */
        $app = require dirname(__DIR__).'/bootstrap/app.php';

        $app->loadEnvironmentFrom('.env.testing');
        TestDatabaseGuard::protect($app);
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }
}
