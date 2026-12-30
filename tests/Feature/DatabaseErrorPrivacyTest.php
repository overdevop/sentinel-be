<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

const PRIVATE_EMAIL = 'persona@example.com';

/** @return array<string, array{Closure(): mixed}> */
function failingQueries(): array
{
    return [
        'con parámetros' => [fn () => DB::select('select * from no_existe where email = ?', [PRIVATE_EMAIL])],
        'con valores literales' => [fn () => DB::select("select * from no_existe where edad = 987654 and email = '".PRIVATE_EMAIL."'")],
        'sin preparar' => [fn () => DB::unprepared("insert into no_existe values ('".PRIVATE_EMAIL."', 987654)")],
        'mezcla de ambos' => [fn () => DB::select("select * from no_existe where id = ? and email = '".PRIVATE_EMAIL."'", [987654])],
        'comilla escapada' => [fn () => DB::select("select * from no_existe where n = 'O''Higgins' and email = '".PRIVATE_EMAIL."'")],
        'texto sin cerrar' => [fn () => DB::select("select * from no_existe where email = '".PRIVATE_EMAIL)],
        'comillas dobles' => [fn () => DB::select('select * from no_existe where email = "'.PRIVATE_EMAIL.'"')],
        'comentario al principio' => [fn () => DB::select('/* '.PRIVATE_EMAIL.' */ select * from no_existe')],
        'comentario de línea al principio' => [fn () => DB::select('-- '.PRIVATE_EMAIL."\nselect * from no_existe")],
        'comentario' => [fn () => DB::select('select * from no_existe /* '.PRIVATE_EMAIL.' */')],
    ];
}

function failureOf(Closure $query): QueryException
{
    try {
        $query();
    } catch (QueryException $exception) {
        return $exception;
    }

    throw new LogicException('La consulta debía fallar.');
}

function expectWithoutPrivateData(string $content): void
{
    foreach ([PRIVATE_EMAIL, '987654', 'Higgins'] as $value) {
        expect($content)->not->toContain($value);
    }
}

it('la excepción no contiene los valores de la consulta', function (Closure $query): void {
    $exception = failureOf($query);

    expectWithoutPrivateData((string) $exception);
    expect($exception->getBindings())->toBe([])
        ->and($exception->errorInfo[1] ?? null)->toBeInt();
})->with(failingQueries());

it('el registro permite localizar el fallo sin los valores', function (Closure $query): void {
    $log = (string) tempnam(sys_get_temp_dir(), 'sentinel-log-');
    config()->set('logging.channels.single.path', $log);
    config()->set('logging.default', 'single');
    // También cuando el código envuelve el error original.
    Route::get('/api/v1/prueba', function () use ($query): never {
        throw new RuntimeException('No se pudo completar', previous: failureOf($query));
    });
    Route::get('/api/v1/directo', $query);

    $wrapped = get('/api/v1/prueba')->assertInternalServerError()->json('error.requestId');
    $direct = get('/api/v1/directo')->assertInternalServerError()->json('error.requestId');
    $content = (string) file_get_contents($log);
    unlink($log);

    expectWithoutPrivateData($content);
    expect($content)->toContain((string) $wrapped)->toContain((string) $direct)
        ->toContain('driverCode')
        ->toContain('tests/Feature/DatabaseErrorPrivacyTest.php');
})->with(failingQueries());

it('un valor no evita la limpieza por parecerse a un fallo temporal', function (string $phrase): void {
    $row = ['uuid' => $phrase.' '.PRIVATE_EMAIL, 'connection' => 'redis', 'queue' => 'default', 'payload' => '{}', 'exception' => ''];
    DB::table('failed_jobs')->insert($row);

    expectWithoutPrivateData((string) failureOf(fn () => DB::table('failed_jobs')->insert($row)));
    // El nombre de la tabla se conserva en la consulta, pero no lo que responde la base de datos.
    $error = failureOf(fn () => DB::select('select * from `'.$phrase.' '.PRIVATE_EMAIL.'`'))->getPrevious();
    expectWithoutPrivateData((string) $error?->getMessage());
})->with(['database is locked', 'Lost connection']);

it('conserva lo que Laravel necesita para reconectar o reintentar', function (string $message, bool $lost): void {
    $connection = DB::connection();
    $detect = fn (string $detector, Throwable $error): mixed => (new ReflectionMethod($connection, $detector))->invoke($connection, $error);

    try {
        (new ReflectionMethod($connection, 'runQueryCallback'))->invoke($connection, 'select 1', [], fn () => throw new PDOException($message));
    } catch (QueryException $exception) {
    }

    $error = ($exception ?? throw new LogicException('Debía fallar.'))->getPrevious() ?? $exception;

    expect($detect('causedByLostConnection', $error))->toBe($lost)
        ->and($detect('causedByConcurrencyError', $error))->toBe(! $lost)
        ->and($error->getMessage())->not->toContain('detalle');
})->with([
    'conexión perdida' => ['MySQL server has gone away: detalle', true],
    'bloqueo' => ['Lock wait timeout exceeded; try restarting transaction: detalle', false],
]);

it('un valor repetido se reconoce sin incluirlo en el error', function (): void {
    $row = ['uuid' => PRIVATE_EMAIL, 'connection' => 'redis', 'queue' => 'default', 'payload' => '{}', 'exception' => ''];
    DB::table('failed_jobs')->insert($row);

    $exception = failureOf(fn () => DB::table('failed_jobs')->insert($row));

    expect($exception)->toBeInstanceOf(UniqueConstraintViolationException::class);
    expectWithoutPrivateData((string) $exception);
});
