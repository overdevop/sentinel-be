<?php

declare(strict_types=1);

use App\Database\QueryOperation;
use App\Database\SqliteConnection;
use App\Modules\Identity\Contracts\Access;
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
        'tabla dinámica' => [fn () => DB::select('select * from `'.PRIVATE_EMAIL.'`')],
        'columna dinámica' => [fn () => DB::table('failed_jobs')->select('uuid')->where(PRIVATE_EMAIL, 1)->get()],
        'orden dinámico' => [fn () => DB::table('failed_jobs')->orderBy(PRIVATE_EMAIL)->get()],
        'texto sin comillas' => [fn () => DB::select('select * from no_existe where email = '.PRIVATE_EMAIL)],
        'solo el valor' => [fn () => DB::select(PRIVATE_EMAIL.' 987654')],
        'valor pegado a la operación' => [fn () => DB::select('selectpersona@example.com')],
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
    // También fragmentos: un valor cortado sigue siendo un dato.
    foreach (['persona', '987654', 'Higgins', 'no_existe'] as $value) {
        expect($content)->not->toContain($value);
    }
}

/** Todo lo que ofrece la excepción y las que contiene. */
function contentsOf(Throwable $exception): string
{
    $contents = [];

    for ($error = $exception; $error !== null; $error = $error->getPrevious()) {
        $contents[] = [(string) $error, $error->getCode(), $error instanceof PDOException ? $error->errorInfo : null];

        if ($error instanceof QueryException) {
            $contents[] = [$error->getSql(), $error->getRawSql(), $error->getBindings(), $error->getConnectionDetails()];
        }

        if ($error instanceof UniqueConstraintViolationException) {
            $contents[] = [$error->index, $error->columns];
        }
    }

    return json_encode($contents, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
}

it('la excepción completa no contiene la consulta ni sus valores', function (Closure $query): void {
    $exception = failureOf($query);

    expectWithoutPrivateData(contentsOf($exception));
    expect($exception->getSql())->toBeIn(array_column(QueryOperation::cases(), 'value'))
        ->and($exception->errorInfo[1] ?? null)->toBeInt();
})->with(failingQueries());

it('reconoce la operación solo con una lista cerrada', function (string $sql, QueryOperation $operation): void {
    expect(QueryOperation::fromSql($sql))->toBe($operation);
})->with([
    ['  SELECT 1', QueryOperation::Select],
    ["insert\ninto t", QueryOperation::Insert],
    ['selectpersona', QueryOperation::Other],
    ['persona', QueryOperation::Other],
    ['/* persona */ select 1', QueryOperation::Other],
    ['', QueryOperation::Other],
]);

it('el registro permite localizar el fallo sin los valores', function (Closure $query): void {
    $log = (string) tempnam(sys_get_temp_dir(), 'sentinel-log-');
    config()->set('logging.channels.single.path', $log);
    config()->set('logging.default', 'single');
    // También cuando el código envuelve el error original.
    Route::middleware(Access::public())->get('/api/v1/prueba', function () use ($query): never {
        throw new RuntimeException('No se pudo completar', previous: failureOf($query));
    });
    Route::middleware(Access::public())->get('/api/v1/directo', $query);

    $wrapped = get('/api/v1/prueba')->assertInternalServerError()->json('error.requestId');
    $direct = get('/api/v1/directo')->assertInternalServerError()->json('error.requestId');
    $content = (string) file_get_contents($log);
    unlink($log);

    expectWithoutPrivateData($content);
    expect($content)->toContain((string) $wrapped)->toContain((string) $direct)
        ->toContain('"operation":')
        ->toContain('driverCode')
        ->toContain('tests/Feature/DatabaseErrorPrivacyTest.php');
})->with(failingQueries());

it('un valor repetido se reconoce sin incluirlo en el error', function (string $value): void {
    $row = ['uuid' => $value, 'connection' => 'redis', 'queue' => 'default', 'payload' => '{}', 'exception' => ''];
    DB::table('failed_jobs')->insert($row);

    $exception = failureOf(fn () => DB::table('failed_jobs')->insert($row));

    expect($exception)->toBeInstanceOf(UniqueConstraintViolationException::class)
        ->and($exception->getCode())->toBe('23000')
        ->and($exception->getSql())->toBe('insert');
    expectWithoutPrivateData(contentsOf($exception));
})->with([
    'simple' => [PRIVATE_EMAIL],
    // Laravel los leería en el mensaje como un bloqueo, una conexión perdida o el nombre de un índice.
    'parecido a un bloqueo' => ['database is locked '.PRIVATE_EMAIL],
    'parecido a una conexión perdida' => ['Lost connection '.PRIVATE_EMAIL],
    'parecido a un índice' => ["x' for key 'persona'"],
]);

/** Conexión sin transacción abierta: dentro de una, Laravel no reconecta. */
function isolatedConnection(): SqliteConnection
{
    config()->set('database.connections.aislada', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    $connection = DB::connection('aislada');

    return $connection instanceof SqliteConnection ? $connection : throw new LogicException('Se esperaba la conexión de SENTINEL.');
}

/** Falla la primera vez con el error indicado y después responde. */
function failOnce(string $message): Closure
{
    $attempts = 0;

    return function () use (&$attempts, $message): string {
        return $attempts++ === 0 ? throw new PDOException($message.': '.PRIVATE_EMAIL) : 'correcto';
    };
}

it('reconecta y repite la consulta si se perdió la conexión', function (): void {
    $connection = isolatedConnection();
    $before = $connection->getPdo();
    $run = new ReflectionMethod($connection, 'run');

    expect($run->invoke($connection, 'select 1', [], failOnce('MySQL server has gone away')))->toBe('correcto')
        ->and($connection->getPdo())->not->toBe($before);
});

it('repite la transacción si hubo un bloqueo', function (string $message): void {
    $connection = isolatedConnection();
    $run = new ReflectionMethod($connection, 'run');
    $query = failOnce($message);

    expect($connection->transaction(fn (): mixed => $run->invoke($connection, 'select 1', [], $query), attempts: 2))->toBe('correcto');
})->with(['Lock wait timeout exceeded; try restarting transaction', 'Deadlock found when trying to get lock']);

it('no repite otros errores', function (): void {
    $connection = isolatedConnection();
    $run = new ReflectionMethod($connection, 'run');
    $query = failOnce('Otro error');

    $exception = failureOf(fn () => $connection->transaction(fn (): mixed => $run->invoke($connection, 'select 1', [], $query), attempts: 2));

    expectWithoutPrivateData(contentsOf($exception));
});

it('conserva el estado SQL como código, que Laravel usa para reintentar', function (): void {
    $connection = isolatedConnection();
    $error = new PDOException(PRIVATE_EMAIL);
    (new ReflectionProperty(Exception::class, 'code'))->setValue($error, '40001');

    $exception = failureOf(fn () => (new ReflectionMethod($connection, 'run'))->invoke($connection, 'update t', [], fn () => throw $error));

    expect($exception->getCode())->toBe('40001')->and($exception->getPrevious()?->getCode())->toBe('40001');
    expectWithoutPrivateData(contentsOf($exception));
});
