<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\IssueActivationLink;
use App\Modules\Identity\Contracts\AuditActor;
use App\Modules\Identity\Models\User;
use Database\Factories\Identity\UserFactory;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Browser;
use Tests\Support\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Estados y códigos que el contrato declara para una operación.
 *
 * Omite 500 y 503, comunes a todas y cubiertos en ErrorResponseTest.
 *
 * @return list<string>
 */
function declaredResponses(string $method, string $path): array
{
    /** @var array{paths: array<string, array<string, array{responses: array<int|string, array{description: string, content?: mixed}>}>>} $contract */
    $contract = json_decode((string) file_get_contents(base_path('docs/openapi.yaml')), true, flags: JSON_THROW_ON_ERROR);
    $declared = [];

    foreach ($contract['paths'][$path][$method]['responses'] as $status => $response) {
        if (in_array((int) $status, [500, 503], true)) {
            continue;
        }

        $codes = (int) $status < 400 ? [isset($response['content']) ? 'con datos' : 'sin contenido'] : explode(', ', $response['description']);
        array_push($declared, ...array_map(fn (string $code): string => "{$status} {$code}", $codes));
    }

    return $declared;
}

/**
 * Estado y código de una respuesta real. Un error debe tener, además, los mismos campos que su ejemplo.
 *
 * @param  TestResponse<Response>  $response
 */
function observedResponse(TestResponse $response): string
{
    $status = $response->getStatusCode();

    if ($status < 400) {
        return $status.($response->getContent() === '' ? ' sin contenido' : ' con datos');
    }

    $code = $response->json('error.code');
    assert(is_string($code));
    $file = base_path('docs/fixtures/error-'.strtolower(str_replace('_', '-', $code)).'.json');
    /** @var array{value: array{error: array<string, mixed>}} $example */
    $example = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

    expect(array_keys((array) $response->json()))->toBe(['error'])
        ->and(array_keys((array) $response->json('error')))->toEqualCanonicalizing(array_keys($example['value']['error']))
        ->and($response->json('error.message'))->toBe($example['value']['error']['message']);

    return "{$status} {$code}";
}

it('responde en cada ruta con los estados y códigos del contrato', function (string $method, string $path, Closure $requests): void {
    User::factory()->withPassword()->create(['email' => 'persona@example.com']);

    /** @var list<TestResponse<Response>> $responses */
    $responses = $requests();

    expect(array_map(observedResponse(...), $responses))->toEqualCanonicalizing(declaredResponses($method, $path));
})->with([
    'token CSRF' => ['get', '/sanctum/csrf-cookie', fn (): array => [(new Browser)->get('/sanctum/csrf-cookie')]],
    'inicio de sesión' => ['post', '/auth/login', function (): array {
        $limited = new Browser;

        foreach (range(1, 5) as $_) {
            $limited->login('persona@example.com', 'incorrecta');
        }

        return [
            (new Browser)->login('persona@example.com', UserFactory::PASSWORD),
            (new Browser)->post('/auth/login'),
            (new Browser)->login('persona@example.com', 'incorrecta'),
            (new Browser)->login('sin-formato', 'incorrecta'),
            $limited->login('persona@example.com', 'incorrecta'),
        ];
    }],
    'cierre de sesión' => ['post', '/auth/logout', function (): array {
        $browser = new Browser;
        $browser->login('persona@example.com', UserFactory::PASSWORD);
        $anonymous = new Browser;
        $anonymous->get('/sanctum/csrf-cookie');

        return [$browser->post('/auth/logout', headers: ['X-XSRF-TOKEN' => '']), $browser->post('/auth/logout'), $anonymous->post('/auth/logout')];
    }],
    'activación' => ['post', '/auth/activate', function (): array {
        $browser = new Browser;
        $browser->get('/sanctum/csrf-cookie');
        $link = app(IssueActivationLink::class)(User::factory()->create()->id, AuditActor::console());
        $data = ['token' => Str::after($link->url, '#token='), 'password' => UserFactory::PASSWORD];
        $limited = new Browser;
        $limited->get('/sanctum/csrf-cookie');

        foreach (range(1, 10) as $_) {
            $limited->post('/auth/activate');
        }

        return [
            (new Browser)->post('/auth/activate', $data),
            $browser->post('/auth/activate', $data),
            $browser->post('/auth/activate', $data),
            $browser->post('/auth/activate'),
            $limited->post('/auth/activate'),
        ];
    }],
    'usuario actual' => ['get', '/me', function (): array {
        $browser = new Browser;
        $browser->login('persona@example.com', UserFactory::PASSWORD);

        return [$browser->get('/api/v1/me'), (new Browser)->get('/api/v1/me')];
    }],
]);

it('responde en el estado de la API con lo que declara el contrato', function (): void {
    // El límite lo aplica nginx: lo comprueba bin/check-environment.
    expect([observedResponse((new Browser)->get('/api/v1/health')), '429 RATE_LIMITED'])
        ->toEqualCanonicalizing(declaredResponses('get', '/health'));
});
