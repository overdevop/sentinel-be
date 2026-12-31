<?php

declare(strict_types=1);

use App\Http\Errors\ApiException;
use App\Http\Errors\ErrorCode;
use App\Modules\Identity\Actions\ActivationLink;
use App\Modules\Identity\Actions\ActivationTokens;
use App\Modules\Identity\Actions\ChangeUserStatus;
use App\Modules\Identity\Actions\IssueActivationLink;
use App\Modules\Identity\Contracts\AuditActor;
use App\Modules\Identity\Contracts\AuditEvent;
use App\Modules\Identity\Contracts\AuditTrail;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Database\Factories\Identity\UserFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Browser;
use Tests\Support\RefreshDatabase;

use function Pest\Laravel\travel;

uses(RefreshDatabase::class);

const NEW_PASSWORD = 'frase nueva ficticia';

function issueLink(User $user): ActivationLink
{
    return app(IssueActivationLink::class)($user->id, AuditActor::console());
}

function tokenOf(ActivationLink $link): string
{
    return Str::after($link->url, '#token=');
}

/** @return TestResponse<Response> */
function activate(string $token, string $password = NEW_PASSWORD, ?Browser $browser = null): TestResponse
{
    $browser ??= new Browser;
    $browser->get('/sanctum/csrf-cookie');

    return $browser->post('/auth/activate', ['token' => $token, 'password' => $password]);
}

it('define la contraseña con el enlace, sin iniciar sesión', function (): void {
    $user = User::factory()->create();
    $link = issueLink($user);
    $browser = new Browser;

    expect($link->url)->toStartWith(config()->string('app.url').'/activar#token=')
        ->and(tokenOf($link))->toMatch('/^[\w-]{43}$/')
        ->and((int) now()->diffInMinutes($link->expiresAt, true))->toBeGreaterThanOrEqual(24 * 60 - 1);

    activate(tokenOf($link), browser: $browser)->assertNoContent();

    $browser->get('/api/v1/me')->assertUnauthorized();
    (new Browser)->login($user->email, NEW_PASSWORD)->assertNoContent();
    expect($user->refresh()->password)->toStartWith('$argon2id$');
});

it('solo guarda el hash del token', function (): void {
    $user = User::factory()->create();
    $token = tokenOf(issueLink($user));

    expect((array) DB::table('activation_tokens')->sole())->toMatchArray(['user_id' => $user->id, 'token_hash' => hash('sha256', $token)])
        ->and(json_encode(DB::table('activation_tokens')->get()))->not->toContain($token);
});

it('responde igual ante cualquier enlace que no sirve', function (): void {
    $used = tokenOf(issueLink(User::factory()->create()));
    activate($used)->assertNoContent();

    $user = User::factory()->create();
    $replaced = tokenOf(issueLink($user));
    issueLink($user);

    $inactive = User::factory()->create();
    $deactivated = tokenOf(issueLink($inactive));
    app(ChangeUserStatus::class)($inactive->id, Status::Inactive, AuditActor::console());

    $reactivated = User::factory()->create();
    $revoked = tokenOf(issueLink($reactivated));
    app(ChangeUserStatus::class)($reactivated->id, Status::Inactive, AuditActor::console());
    app(ChangeUserStatus::class)($reactivated->id, Status::Active, AuditActor::console());

    // Desactivada sin pasar por la operación: el enlace sigue guardado.
    $bypassed = User::factory()->create();
    $pending = tokenOf(issueLink($bypassed));
    User::query()->whereKey($bypassed->id)->update(['status' => Status::Inactive]);

    $responses = array_map(activate(...), [$used, $replaced, $deactivated, $revoked, $pending, 'inexistente']);

    foreach ($responses as $response) {
        $response->assertUnprocessable()->assertJsonPath('error.code', 'ACTIVATION_TOKEN_INVALID');
    }

    expect(array_unique(array_map(fn (TestResponse $response): string => (string) preg_replace('/"requestId":"[^"]+"/', '', (string) $response->getContent()), $responses)))->toHaveCount(1)
        ->and(User::query()->whereNotNull('password')->count())->toBe(1);
});

it('un cambio de la cuenta invalida el enlace, aunque se haga con una consulta masiva y se revierta', function (Closure $change): void {
    $user = User::factory()->create();
    $token = tokenOf(issueLink($user));

    $change();

    expect($user->refresh()->status)->toBe(Status::Active)->and($user->password)->toBeNull();
    activate($token)->assertUnprocessable()->assertJsonPath('error.code', 'ACTIVATION_TOKEN_INVALID');
    // Un enlace nuevo sí corresponde a la cuenta actual.
    activate(tokenOf(issueLink($user)))->assertNoContent();
})->with([
    'desactivada y reactivada' => [function (): void {
        User::query()->update(['status' => Status::Inactive]);
        User::query()->update(['status' => Status::Active]);
    }],
    'con la versión manipulada' => [function (): void {
        User::query()->update(['status' => Status::Inactive, 'session_version' => 0]);
        User::query()->update(['status' => Status::Active, 'session_version' => 0]);
    }],
]);

it('la fecha de activación se registra una vez y no se puede retirar', function (): void {
    $user = User::factory()->create();
    User::query()->update(['activated_at' => now()]);
    expect($user->refresh()->activated_at)->toBeNull();

    activate(tokenOf(issueLink($user)))->assertNoContent();
    $activatedAt = $user->refresh()->activated_at;
    expect($activatedAt)->not->toBeNull();

    User::query()->update(['password' => null, 'activated_at' => null]);
    expect($user->refresh()->activated_at)->toEqual($activatedAt)
        ->and(fn () => issueLink($user))->toThrow(fn (ApiException $exception) => expect($exception->error)->toBe(ErrorCode::UserAlreadyActivated));
});

it('vence a las 24 horas', function (int $minutes, bool $valid): void {
    $token = tokenOf(issueLink(User::factory()->create()));
    travel($minutes)->minutes();

    expect(activate($token)->getStatusCode())->toBe($valid ? 204 : 422);
})->with([[24 * 60 - 1, true], [24 * 60, false]]);

it('rechaza una contraseña no válida sin gastar el enlace ni repetirla', function (mixed $password): void {
    $token = tokenOf(issueLink(User::factory()->create()));
    $browser = new Browser;
    $browser->get('/sanctum/csrf-cookie');

    $response = $browser->post('/auth/activate', ['token' => $token, 'password' => $password])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_FAILED');

    expect(array_keys((array) $response->json('error.details.fields')))->toBe(['password'])
        ->and($response->getContent())->not->toContain($token);

    if (is_string($password) && $password !== '') {
        expect($response->getContent())->not->toContain($password);
    }

    activate($token)->assertNoContent();
})->with([
    'corta' => ['catorce-letras'],
    'larga' => [str_repeat('x', 129)],
    'común' => ['123456789012345'],
    'solo espacios' => [str_repeat(' ', 20)],
    'dos líneas' => ["frase de prueba\nficticia"],
    'lista' => [['frase nueva ficticia']],
    'vacía' => [''],
]);

it('no revela si el enlace sirve cuando la contraseña no es válida', function (): void {
    $valid = activate(tokenOf(issueLink(User::factory()->create())), 'corta');
    $invalid = activate('inexistente', 'corta');

    expect($valid->json('error.details'))->toBe($invalid->json('error.details'));
});

it('conserva los espacios de la contraseña', function (): void {
    $user = User::factory()->create();
    activate(tokenOf(issueLink($user)), '  '.NEW_PASSWORD.' ')->assertNoContent();

    (new Browser)->login($user->email, NEW_PASSWORD)->assertUnprocessable();
    (new Browser)->login($user->email, '  '.NEW_PASSWORD.' ')->assertNoContent();
});

it('exige el token CSRF y limita los intentos', function (): void {
    $browser = new Browser;
    $browser->post('/auth/activate', ['token' => 'x', 'password' => NEW_PASSWORD])->assertStatus(419);

    foreach (range(1, 9) as $_) {
        activate('inexistente', browser: $browser)->assertUnprocessable();
    }

    foreach (range(1, 2) as $_) {
        $response = activate('inexistente', browser: $browser);
    }

    $response->assertTooManyRequests()->assertJsonPath('error.code', 'RATE_LIMITED');
});

it('no emite un enlace de alta para una cuenta activada, desactivada o inexistente', function (Closure $id, ErrorCode $code): void {
    /** @var string $user */
    $user = $id();

    expect(fn () => app(IssueActivationLink::class)($user, AuditActor::console()))
        ->toThrow(fn (ApiException $exception) => expect($exception->error)->toBe($code));
    expect(DB::table('activation_tokens')->count())->toBe(0)->and(DB::table('audit_entries')->count())->toBe(0);
})->with([
    'activada' => [fn (): string => User::factory()->withPassword()->create()->id, ErrorCode::UserAlreadyActivated],
    'desactivada' => [fn (): string => User::factory()->inactive()->create()->id, ErrorCode::UserInactive],
    'inexistente' => [fn (): string => (string) Str::ulid(), ErrorCode::NotFound],
]);

it('audita la emisión y la activación sin datos sensibles', function (): void {
    $user = User::factory()->create();
    $token = tokenOf(issueLink($user));
    $log = Log::spy();
    activate($token)->assertNoContent();

    $entries = DB::table('audit_entries')->get();
    expect($entries->map(fn (stdClass $entry): array => [$entry->action, $entry->actor_type, $entry->actor_id, $entry->entity_id])->all())->toEqualCanonicalizing([
        ['user.activation_issued', 'console', null, $user->id],
        ['user.activated', 'user', $user->id, $user->id],
    ]);

    foreach ([$token, hash('sha256', $token), NEW_PASSWORD, $user->email] as $secret) {
        expect((string) json_encode($entries))->not->toContain($secret);
    }

    $log->shouldNotHaveReceived('error');
});

it('no cambia nada ni expone el token si no se puede auditar', function (): void {
    $user = User::factory()->create();
    $token = tokenOf(issueLink($user));
    app()->bind(AuditTrail::class, fn (): AuditTrail => new class implements AuditTrail
    {
        public function record(AuditEvent $event): void
        {
            throw new RuntimeException('sin auditoría');
        }
    });
    $log = Log::spy();

    $response = activate($token)->assertInternalServerError();

    expect($user->refresh()->password)->toBeNull()
        ->and(app(ActivationTokens::class)->owner($token))->toBe($user->id)
        ->and($response->getContent())->not->toContain($token);
    $log->shouldHaveReceived('error')->withArgs(function (string $message, array $context) use ($token): bool {
        $content = $message.print_r(array_map(fn (mixed $value): string => $value instanceof Throwable ? (string) $value : (string) json_encode($value), $context), true);

        return ! str_contains($content, $token) && ! str_contains($content, NEW_PASSWORD);
    });
});

it('termina las sesiones con cualquier cambio de estado o de contraseña', function (Closure $change): void {
    $user = User::factory()->withPassword()->create();
    $browser = new Browser;
    $browser->login($user->email, UserFactory::PASSWORD)->assertNoContent();
    $browser->get('/api/v1/me')->assertOk();

    $change($user);

    $browser->get('/api/v1/me')->assertUnauthorized();
})->with([
    'operación' => [function (User $user): void {
        app(ChangeUserStatus::class)($user->id, Status::Inactive, AuditActor::console());
        app(ChangeUserStatus::class)($user->id, Status::Active, AuditActor::console());
    }],
    'consulta masiva' => [function (): void {
        User::query()->update(['status' => Status::Inactive]);
        User::query()->update(['status' => Status::Active]);
    }],
    'versión manipulada' => [function (): void {
        User::query()->update(['status' => Status::Inactive, 'session_version' => 0]);
        User::query()->update(['status' => Status::Active, 'session_version' => 0]);
    }],
    'contraseña cambiada y repuesta' => [function (User $user): void {
        $password = $user->password;
        User::query()->update(['password' => null]);
        User::query()->update(['password' => $password]);
    }],
]);

it('conserva la sesión si cambia otro dato', function (): void {
    $user = User::factory()->withPassword()->create();
    $browser = new Browser;
    $browser->login($user->email, UserFactory::PASSWORD)->assertNoContent();

    User::query()->update(['name' => 'Otro nombre', 'session_version' => 7]);

    $browser->get('/api/v1/me')->assertOk();
    expect($user->refresh()->session_version)->toBe(0);
});

it('no desactiva al último administrador de plataforma que puede entrar', function (Closure $other, bool $allowed): void {
    $user = User::factory()->withPassword()->platformAdministrator()->create();
    $other();
    $change = fn (): ?User => app(ChangeUserStatus::class)($user->id, Status::Inactive, AuditActor::console());

    if ($allowed) {
        expect($change()?->status)->toBe(Status::Inactive);

        return;
    }

    expect($change)->toThrow(fn (ApiException $exception) => expect($exception->error)->toBe(ErrorCode::LastPlatformAdmin));
    expect($user->refresh()->status)->toBe(Status::Active)->and(DB::table('audit_entries')->count())->toBe(0);
})->with([
    'es el único' => [fn () => User::factory()->withPassword()->create(), false],
    'el otro está desactivado' => [fn () => User::factory()->withPassword()->platformAdministrator()->inactive()->create(), false],
    'el otro no ha activado su cuenta' => [fn () => User::factory()->platformAdministrator()->create(), false],
    'el otro puede entrar' => [fn () => User::factory()->withPassword()->platformAdministrator()->create(), true],
]);

it('audita cada cambio de estado, y ninguno si no cambia', function (): void {
    $user = User::factory()->create();
    $change = app(ChangeUserStatus::class);

    expect($change($user->id, Status::Active, AuditActor::console())?->status)->toBe(Status::Active)
        ->and(DB::table('audit_entries')->count())->toBe(0)
        ->and($change($user->id, Status::Inactive, AuditActor::console())?->session_version)->toBe(1)
        ->and($change((string) Str::ulid(), Status::Inactive, AuditActor::console()))->toBeNull()
        ->and((array) DB::table('audit_entries')->sole())->toMatchArray(['action' => 'user.status_changed', 'entity_id' => $user->id, 'metadata' => '{"status":"inactive"}']);
});
