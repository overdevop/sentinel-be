<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Support\Facades\DB;
use Tests\Support\DisposableDatabase;
use Tests\Support\TestDatabaseGuard;

// Estas pruebas describen el modo predeterminado, con SQLite. test:integration las omite.
pest()->group('sqlite');

const STOPPED = 'Pruebas detenidas para proteger tus datos';

dataset('ejecutores', ['Pest' => 'vendor/bin/pest', 'PHPUnit' => 'vendor/bin/phpunit']);

it('ignora las variables de conexión heredadas de la terminal', function (string $runner): void {
    $external = new DisposableDatabase;

    $process = $external->runProbe($runner, [
        'APP_ENV' => 'local',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => $external->path,
        'DB_URL' => 'sqlite:///'.$external->path,
    ]);

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput())
        ->and($external->isUntouched())->toBeTrue();
})->with('ejecutores');

it('se detiene si la configuración en caché apunta a otra base', function (string $runner): void {
    $external = new DisposableDatabase;
    $cache = $external->directory.'/config.php';

    config()->set('database.connections.sqlite.database', $external->path);
    file_put_contents($cache, '<?php return '.var_export(config()->all(), true).';');

    $process = $external->runProbe($runner, ['APP_CONFIG_CACHE' => $cache]);

    expect($process->getExitCode())->not->toBe(0)
        ->and($process->getOutput().$process->getErrorOutput())->toContain(STOPPED)
        ->and($external->isUntouched())->toBeTrue();
})->with('ejecutores');

it('se detiene aunque se omita el arranque de las pruebas', function (): void {
    $external = new DisposableDatabase;

    $process = $external->runProbe('vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php', [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => $external->path,
    ]);

    expect($process->getExitCode())->not->toBe(0)
        ->and($process->getOutput())->toContain(STOPPED)
        ->and($external->isUntouched())->toBeTrue();
});

it('rechaza una configuración no autorizada', function (array $changes, string $reason): void {
    $config = new Repository([
        'app' => ['env' => 'testing'],
        'database' => [
            'default' => 'sqlite',
            'connections' => [
                'sqlite' => ['driver' => 'sqlite', 'database' => ':memory:'],
                'mariadb' => ['driver' => 'mariadb', 'database' => 'sentinel'],
            ],
        ],
    ]);
    $config->set($changes);

    expect(fn () => TestDatabaseGuard::enforce($config, mariaDb: false))->toThrow(RuntimeException::class, $reason);
})->with([
    'otro entorno' => [['app.env' => 'local'], 'el entorno no es "testing"'],
    'otro motor' => [['database.default' => 'mariadb'], 'no usa SQLite'],
    'conexión inexistente' => [['database.default' => 'otra'], 'no usa SQLite'],
    'sin conexión' => [['database.default' => null], 'no usa SQLite'],
    'archivo' => [['database.connections.sqlite.database' => '/tmp/ejemplo.sqlite'], 'no está en memoria'],
    'URL' => [['database.connections.sqlite.url' => 'mariadb://ejemplo'], 'destino alternativo'],
    'escritura separada' => [['database.connections.sqlite.write' => ['database' => 'ejemplo']], 'destino alternativo'],
]);

it('elimina las conexiones que no son de prueba', function (): void {
    expect(array_keys(config()->array('database.connections')))->toBe(['sqlite'])
        ->and(DB::connection()->getDatabaseName())->toBe(':memory:')
        ->and(fn () => DB::connection('mariadb'))->toThrow(InvalidArgumentException::class);
});

it('en integración solo permite la base de pruebas local', function (array $changes, ?string $reason): void {
    $config = new Repository([
        'app' => ['env' => 'testing'],
        'database' => [
            'default' => 'mariadb',
            'connections' => ['mariadb' => [
                'driver' => 'mariadb',
                'host' => '127.0.0.1',
                'database' => 'sentinel_testing',
                'username' => 'sentinel_testing',
                'unix_socket' => '',
            ]],
        ],
    ]);
    $config->set($changes);
    $enforce = fn () => TestDatabaseGuard::enforce($config, mariaDb: true);

    $reason === null
        ? expect($enforce)->not->toThrow(RuntimeException::class)
        : expect($enforce)->toThrow(RuntimeException::class, $reason);
})->with([
    'base de pruebas' => [[], null],
    'base de desarrollo' => [['database.connections.mariadb.database' => 'sentinel'], 'no usa la base de pruebas'],
    'otro usuario' => [['database.connections.mariadb.username' => 'root'], 'no usa la base de pruebas'],
    'otro servidor' => [['database.connections.mariadb.host' => 'db.example.com'], 'no es local'],
    'socket' => [['database.connections.mariadb.unix_socket' => '/tmp/otro.sock'], 'destino alternativo'],
    'otro motor' => [['database.connections.mariadb.driver' => 'sqlite'], 'no usa MariaDB'],
    'otro entorno' => [['app.env' => 'production'], 'el entorno no es "testing"'],
]);
