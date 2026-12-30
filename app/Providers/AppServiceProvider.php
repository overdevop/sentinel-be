<?php

declare(strict_types=1);

namespace App\Providers;

use App\Database\MariaDbConnection;
use App\Database\SqliteConnection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Los argumentos de una función pueden contener contraseñas o consultas: no deben llegar a los registros.
        ini_set('zend.exception_ignore_args', '1');

        // Los errores de consulta no deben contener datos (app/Database/WithoutQueryValues.php).
        Connection::resolverFor('mariadb', fn (...$arguments): MariaDbConnection => new MariaDbConnection(...$arguments));
        Connection::resolverFor('sqlite', fn (...$arguments): SqliteConnection => new SqliteConnection(...$arguments));
    }

    public function boot(): void
    {
        // Fuera de producción, un atributo inexistente o una consulta N+1 es un error visible.
        Model::shouldBeStrict(! $this->app->isProduction());

        DB::prohibitDestructiveCommands($this->app->isProduction());

        Date::use(CarbonImmutable::class);
    }
}
