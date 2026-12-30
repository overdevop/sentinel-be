<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Database\Factories\Identity\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Browser;

use function Pest\Laravel\travel;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Route::middleware(['api', ...Access::user()])->prefix('api/v1')->group(function (): void {
        Route::get('prueba', fn () => ['id' => Auth::id()]);
        Route::post('prueba', fn () => ['id' => Auth::id()]);
    });
});

/** @return array{User, Browser} */
function loggedIn(): array
{
    $user = User::factory()->withPassword()->create();
    $browser = new Browser;
    $browser->login($user->email, UserFactory::PASSWORD)->assertNoContent();

    return [$user, $browser];
}

/** @param  TestResponse<Response>  $response */
function withoutRequestId(TestResponse $response): string
{
    return (string) preg_replace('/"requestId":"[^"]+"/', '', (string) $response->getContent());
}

it('inicia sesión y reconoce al usuario en la API', function (): void {
    [$user, $browser] = loggedIn();

    $browser->get('/api/v1/prueba')->assertOk()->assertExactJson(['id' => $user->id]);
    $browser->post('/api/v1/prueba')->assertOk();
});

it('acepta el correo sin distinguir mayúsculas ni espacios', function (): void {
    User::factory()->withPassword()->create(['email' => 'persona@example.com']);

    (new Browser)->login(' Persona@Example.com ', UserFactory::PASSWORD)->assertNoContent();
});

it('guarda la contraseña con Argon2id y no la expone', function (): void {
    $user = User::factory()->withPassword()->create();

    expect($user->password)->toStartWith('$argon2id$')
        ->and($user->toArray())->not->toHaveKey('password')
        ->and(Hash::check(UserFactory::PASSWORD.'x', (string) $user->password))->toBeFalse();
});

it('usa un coste de Argon2id suficiente', function (): void {
    /** @var array{argon: array{memory: int, time: int}} $hashing */
    $hashing = require config_path('hashing.php');

    expect($hashing['argon']['memory'])->toBeGreaterThanOrEqual(65536)->and($hashing['argon']['time'])->toBeGreaterThanOrEqual(4);
});

it('responde igual ante cualquier credencial incorrecta', function (): void {
    User::factory()->withPassword()->create(['email' => 'activa@example.com']);
    User::factory()->withPassword()->inactive()->create(['email' => 'inactiva@example.com']);
    User::factory()->create(['email' => 'sin-activar@example.com']);

    $responses = [
        (new Browser)->login('activa@example.com', 'otra-clave-ficticia'),
        (new Browser)->login('inactiva@example.com', UserFactory::PASSWORD),
        (new Browser)->login('sin-activar@example.com', UserFactory::PASSWORD),
        (new Browser)->login('nadie@example.com', UserFactory::PASSWORD),
    ];

    foreach ($responses as $response) {
        $response->assertUnprocessable()->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }

    expect(array_unique(array_map(withoutRequestId(...), $responses)))->toHaveCount(1);
});

it('realiza el mismo trabajo aunque la cuenta no exista', function (): void {
    $hash = Hash::spy();

    (new Browser)->login('nadie@example.com', UserFactory::PASSWORD);

    $hash->shouldHaveReceived('make')->once();
});

it('valida los datos sin repetirlos en la respuesta', function (array $data, string $field): void {
    $browser = new Browser;
    $browser->get('/sanctum/csrf-cookie');
    $response = $browser->post('/auth/login', $data)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_FAILED');

    expect($response->json('error.details.fields'))->toHaveKey($field)
        ->and($response->getContent())->not->toContain('dato-enviado');
})->with([
    'sin correo' => [['password' => 'dato-enviado'], 'email'],
    'correo no válido' => [['email' => 'dato-enviado', 'password' => 'x'], 'email'],
    'correo como lista' => [['email' => ['dato-enviado'], 'password' => 'x'], 'email'],
    'sin contraseña' => [['email' => 'persona@example.com'], 'password'],
    'contraseña demasiado larga' => [['email' => 'persona@example.com', 'password' => str_repeat('dato-enviado', 11)], 'password'],
]);

it('rechaza una escritura sin un token CSRF válido', function (string $uri, array $headers): void {
    [, $browser] = loggedIn();

    $browser->post($uri, [], $headers)->assertStatus(419)->assertJsonPath('error.code', 'CSRF_TOKEN_MISMATCH');
})->with(['/auth/login', '/auth/logout', '/api/v1/prueba'])->with([
    'sin token' => [['X-XSRF-TOKEN' => '']],
    'token alterado' => [['X-XSRF-TOKEN' => 'alterado']],
    'sin token, desde el mismo origen' => [['X-XSRF-TOKEN' => '', 'Sec-Fetch-Site' => 'same-origin']],
]);

it('cambia el identificador y el token al iniciar sesión', function (): void {
    $user = User::factory()->withPassword()->create();
    $browser = new Browser;
    $browser->get('/sanctum/csrf-cookie');
    $before = $browser->withStolenCookies();
    $browser->login($user->email, UserFactory::PASSWORD);

    $before->get('/api/v1/prueba')->assertUnauthorized();
    $browser->post('/api/v1/prueba', [], ['X-XSRF-TOKEN' => (string) $before->cookie('XSRF-TOKEN')])->assertStatus(419);
    $browser->get('/api/v1/prueba')->assertOk();
});

it('permite que otra persona inicie sesión en el mismo navegador', function (): void {
    [, $browser] = loggedIn();
    $previous = $browser->withStolenCookies();
    $other = User::factory()->withPassword('otra-clave-ficticia')->create();

    $browser->login($other->email, 'otra-clave-ficticia')->assertNoContent();

    $browser->get('/api/v1/prueba')->assertOk()->assertExactJson(['id' => $other->id]);
    $previous->get('/api/v1/prueba')->assertUnauthorized();
});

it('invalida la sesión al cerrarla', function (): void {
    [, $browser] = loggedIn();
    $stolen = $browser->withStolenCookies();

    $browser->post('/auth/logout')->assertNoContent();

    $browser->get('/api/v1/prueba')->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');
    $stolen->get('/api/v1/prueba')->assertUnauthorized();
});

it('responde 401 sin sesión', function (): void {
    (new Browser)->get('/api/v1/prueba')->assertUnauthorized();
    // Un token de servicio todavía no es una credencial válida.
    (new Browser)->get('/api/v1/prueba', ['Authorization' => 'Bearer 1|ficticio'])->assertUnauthorized();

    $browser = new Browser;
    $browser->get('/sanctum/csrf-cookie')->assertNoContent();
    $browser->post('/auth/logout')->assertUnauthorized();
});

it('termina las sesiones abiertas al desactivar la cuenta', function (): void {
    [$user, $browser] = loggedIn();
    $user->status = Status::Inactive;
    $user->save();

    $browser->get('/api/v1/prueba')->assertUnauthorized();
});

it('no recupera una sesión anterior al reactivar la cuenta', function (bool $usedWhileInactive): void {
    [$user, $browser] = loggedIn();
    $user->status = Status::Inactive;
    $user->save();

    if ($usedWhileInactive) {
        $browser->get('/api/v1/prueba')->assertUnauthorized();
    }

    $user->status = Status::Active;
    $user->save();

    $browser->get('/api/v1/prueba')->assertUnauthorized();
    $browser->login($user->email, UserFactory::PASSWORD)->assertNoContent();
    $browser->get('/api/v1/prueba')->assertOk();
})->with(['usada mientras estaba desactivada' => true, 'sin usar' => false]);

it('termina las sesiones abiertas al cambiar o retirar la contraseña', function (?string $password): void {
    [$user, $browser] = loggedIn();
    $user->password = $password;
    $user->save();

    $browser->get('/api/v1/prueba')->assertUnauthorized();
})->with(['nueva-clave-ficticia', null]);

it('termina la sesión a las 12 horas, aunque siga en uso', function (): void {
    [, $browser] = loggedIn();

    foreach (range(1, 11) as $_) {
        travel(1)->hours();
        $browser->get('/api/v1/prueba')->assertOk();
    }

    travel(1)->hours();
    $browser->get('/api/v1/prueba')->assertUnauthorized();
    $browser->post('/auth/logout')->assertUnauthorized();
})->group('sqlite');

it('limita los intentos por correo y dirección', function (): void {
    $browser = new Browser('10.1.'.random_int(0, 255).'.'.random_int(1, 254));
    User::factory()->withPassword()->create(['email' => 'persona@example.com']);

    foreach (range(1, 5) as $_) {
        $browser->login('persona@example.com', 'x')->assertUnprocessable();
    }

    $response = $browser->login('Persona@example.com', UserFactory::PASSWORD)
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'RATE_LIMITED');

    expect($response->json('error.details.retryAfterSeconds'))->toBe((int) $response->headers->get('Retry-After'))
        ->and((int) $response->headers->get('Retry-After'))->toBeGreaterThan(0);

    $browser->login('otra@example.com', 'x')->assertUnprocessable();
    (new Browser)->login('persona@example.com', UserFactory::PASSWORD)->assertNoContent();
});

it('limita los intentos por dirección aunque cambie el correo', function (): void {
    $browser = new Browser;

    foreach (range(1, 20) as $i) {
        $browser->login("persona{$i}@example.com", 'x')->assertUnprocessable();
    }

    $browser->login('persona21@example.com', 'x')->assertTooManyRequests();
});

it('protege las cookies y evita que se guarden las respuestas', function (): void {
    $response = (new Browser)->get('/sanctum/csrf-cookie');
    $session = $response->getCookie('sentinel_session', false);
    $csrf = $response->getCookie('XSRF-TOKEN', false);

    foreach ([$session, $csrf] as $cookie) {
        expect($cookie?->isSecure())->toBeTrue()
            ->and($cookie?->getSameSite())->toBe('lax')
            ->and($cookie?->getDomain())->toBeNull();
    }

    expect($session?->isHttpOnly())->toBeTrue()
        ->and($csrf?->isHttpOnly())->toBeFalse()
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});
