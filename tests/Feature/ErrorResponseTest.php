<?php

declare(strict_types=1);

use App\Http\Errors\ApiException;
use App\Http\Errors\ErrorCode;
use App\Modules\Identity\Contracts\Access;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

use function Pest\Laravel\get;
use function Pest\Laravel\post;

function throwOnRequest(Closure $exception): void
{
    Route::middleware(Access::public())->get('/api/v1/prueba', fn () => throw $exception());
}

function databaseFailure(int $driverCode): QueryException
{
    $previous = new PDOException('Duplicate entry persona@example.com');
    $previous->errorInfo = ['HY000', $driverCode, 'detalle interno'];

    return new QueryException('mariadb', 'select * from users where email = ?', ['persona@example.com'], $previous);
}

it('responde cada error con el formato del contrato', function (Closure $exception, int $status, string $code): void {
    throwOnRequest($exception);

    $response = get('/api/v1/prueba')->assertStatus($status)->assertJsonPath('error.code', $code);

    expect(array_keys($response->json('error')))->toBe(['code', 'message', 'requestId', 'details'])
        ->and($response->json('error.requestId'))->toBe($response->headers->get('X-Request-Id'))
        ->and($response->getContent())->toContain('"details":{');
})->with([
    '400' => [fn () => new HttpException(400), 400, 'BAD_REQUEST'],
    '401' => [fn () => new AuthenticationException, 401, 'UNAUTHENTICATED'],
    '403' => [fn () => new AuthorizationException, 403, 'FORBIDDEN'],
    '404' => [fn () => new HttpException(404), 404, 'NOT_FOUND'],
    '409' => [fn () => new ApiException(ErrorCode::MembershipExists), 409, 'MEMBERSHIP_EXISTS'],
    '419' => [fn () => new TokenMismatchException, 419, 'CSRF_TOKEN_MISMATCH'],
    '422' => [fn () => ValidationException::withMessages(['email' => 'No es válido.']), 422, 'VALIDATION_FAILED'],
    '429' => [fn () => new HttpException(429), 429, 'RATE_LIMITED'],
    '500' => [fn () => new RuntimeException, 500, 'INTERNAL_ERROR'],
    '503' => [fn () => new HttpException(503), 503, 'SERVICE_UNAVAILABLE'],
    'base de datos no disponible' => [fn () => databaseFailure(2002), 503, 'SERVICE_UNAVAILABLE'],
    'otro error de base de datos' => [fn () => databaseFailure(1062), 500, 'INTERNAL_ERROR'],
]);

it('coincide con los ejemplos del contrato', function (): void {
    $documented = [];

    foreach (glob(base_path('docs/fixtures/error-*.json')) ?: [] as $file) {
        /** @var array{summary: string, value: array{error: array{code: string, message: string}}} $fixture */
        $fixture = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $error = $fixture['value']['error'];
        $documented[$error['code']] = [(int) $fixture['summary'], $error['message']];
    }

    $implemented = [];

    foreach (ErrorCode::cases() as $case) {
        $implemented[$case->value] = [$case->status(), $case->message()];
    }

    expect($implemented)->toEqualCanonicalizing($documented)
        ->and(array_keys($implemented))->toEqualCanonicalizing(array_keys($documented));
});

it('no revela información interna, tampoco en modo de depuración', function (Closure $exception): void {
    config()->set('app.debug', true);
    throwOnRequest($exception);

    $content = (string) get('/api/v1/prueba')->getContent();

    foreach (['secreto', 'select', 'persona@example.com', 'trace', '.php'] as $internal) {
        expect($content)->not->toContain($internal);
    }
})->with([
    'excepción' => [fn () => new RuntimeException('secreto en /ruta/archivo.php')],
    'error HTTP' => [fn () => new ConflictHttpException('secreto')],
    'consulta' => [fn () => databaseFailure(1062)],
]);

it('indica los campos no válidos', function (): void {
    throwOnRequest(fn () => ValidationException::withMessages(['email' => 'No es válido.']));

    get('/api/v1/prueba')->assertJsonPath('error.details.fields.email', ['No es válido.']);
});

it('indica cuánto esperar al superar el límite de solicitudes', function (): void {
    Route::middleware([...Access::public(), 'throttle:1,1'])->get('/api/v1/prueba', fn () => 'ok');
    get('/api/v1/prueba')->assertOk();

    $response = get('/api/v1/prueba')->assertTooManyRequests();

    expect($response->json('error.details.retryAfterSeconds'))->toBeGreaterThan(0)
        ->toBe((int) $response->headers->get('Retry-After'));
});

it('responde a un método no permitido', function (): void {
    Route::middleware(Access::public())->get('/api/v1/prueba', fn () => 'ok');

    post('/api/v1/prueba')->assertStatus(405)->assertJsonPath('error.code', 'METHOD_NOT_ALLOWED')->assertHeader('Allow');
});

it('permite localizar el error en el registro, sin los valores de la consulta', function (): void {
    $log = tempnam(sys_get_temp_dir(), 'sentinel-log-');
    config()->set('logging.channels.single.path', $log);
    config()->set('logging.default', 'single');

    Route::middleware(Access::public())->get('/api/v1/prueba', fn () => DB::select('select * from no_existe where email = ?', ['persona@example.com']));

    $id = get('/api/v1/prueba')->assertInternalServerError()->json('error.requestId');
    $content = (string) file_get_contents((string) $log);
    unlink((string) $log);

    expect($content)->toContain((string) $id)
        ->toContain('"operation":"select"')
        ->toContain('tests/Feature/ErrorResponseTest.php')
        ->and($content)->not->toContain('persona@example.com')
        ->and($content)->not->toContain('no_existe');
});

it('no acepta un identificador de solicitud externo', function (): void {
    $first = get('/', ['X-Request-Id' => 'falso'])->headers->get('X-Request-Id');
    $second = get('/')->headers->get('X-Request-Id');

    expect($first)->toMatch('/^[0-9a-z]{26}$/')
        ->and($first)->not->toBe($second);
});
