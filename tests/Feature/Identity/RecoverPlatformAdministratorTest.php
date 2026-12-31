<?php

declare(strict_types=1);

use App\Http\Errors\ApiException;
use App\Http\Errors\ErrorCode;
use App\Modules\Identity\Actions\IssueActivationLink;
use App\Modules\Identity\Actions\RecoverPlatformAdministrator;
use App\Modules\Identity\Contracts\AuditActor;
use App\Modules\Identity\Contracts\AuditEvent;
use App\Modules\Identity\Contracts\AuditTrail;
use App\Modules\Identity\Models\PlatformAdministrator;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Database\Factories\Identity\UserFactory;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as Routes;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use Tests\Support\Browser;
use Tests\Support\RefreshDatabase;

use function Pest\Laravel\artisan;
use function Pest\Laravel\travel;

uses(RefreshDatabase::class);

const RECOVERED_PASSWORD = 'frase recuperada ficticia';

/** @param  array<string, string>  $options */
function recoverCommand(array $options = ['--email' => 'plataforma@example.com']): PendingCommand
{
    $command = artisan('sentinel:recover-platform-admin', $options);

    return $command instanceof PendingCommand ? $command : throw new LogicException('El comando se ejecutó sin esperar las respuestas.');
}

function administrator(Status $status = Status::Active): User
{
    return User::factory()->withPassword()->platformAdministrator()->create(['email' => 'plataforma@example.com', 'status' => $status]);
}

function recoveredToken(User $user): string
{
    return Str::after(app(RecoverPlatformAdministrator::class)($user->id)->url ?? '', '#token=');
}

function activateWith(string $token): int
{
    $browser = new Browser;
    $browser->get('/sanctum/csrf-cookie');

    return $browser->post('/auth/activate', ['token' => $token, 'password' => RECOVERED_PASSWORD])->getStatusCode();
}

function nothingChanged(User $user): void
{
    $before = $user->password;
    expect($user->refresh()->password)->toBe($before)
        ->and($user->session_version)->toBe(0)
        ->and(DB::table('activation_tokens')->count())->toBe(0)
        ->and(DB::table('audit_entries')->count())->toBe(0);
}

it('recupera al administrador: invalida la contraseña y las sesiones, y el enlace define otra', function (Status $status): void {
    $user = administrator();
    $browser = new Browser;
    $browser->login($user->email, UserFactory::PASSWORD)->assertNoContent();
    User::query()->whereKey($user->id)->update(['status' => $status]);

    recoverCommand()
        ->expectsConfirmation('¿Quieres continuar?', 'yes')
        ->expectsOutputToContain('/activar#token=')
        ->assertSuccessful();

    $user->refresh();
    expect($user->password)->toBeNull()->and($user->status)->toBe(Status::Active)
        ->and($user->isPlatformAdministrator())->toBeTrue();
    $browser->get('/api/v1/me')->assertUnauthorized();
    (new Browser)->login($user->email, UserFactory::PASSWORD)->assertUnprocessable();

    $actions = DB::table('audit_entries')->where('actor_type', 'console')->pluck('action')->all();
    expect($actions)->toEqualCanonicalizing($status === Status::Inactive
        ? ['user.status_changed', 'platform_administrator.recovered']
        : ['platform_administrator.recovered']);
})->with([[Status::Active], [Status::Inactive]]);

it('el enlace de recuperación sirve una vez, durante 15 minutos, aunque la cuenta ya estuviera activada', function (): void {
    $user = administrator();
    $token = recoveredToken($user);

    expect(activateWith($token))->toBe(204)->and(activateWith($token))->toBe(422);
    (new Browser)->login($user->email, RECOVERED_PASSWORD)->assertNoContent();

    $expired = recoveredToken($user);
    travel(15)->minutes();
    expect(activateWith($expired))->toBe(422);
});

it('una segunda recuperación reemplaza el enlace anterior', function (): void {
    $user = administrator();
    [$first, $second] = [recoveredToken($user), recoveredToken($user)];

    expect(activateWith($first))->toBe(422)->and(activateWith($second))->toBe(204);
});

it('un alta no reemplaza una recuperación pendiente ni vencida', function (Closure $prepare, int $minutes, int $result): void {
    /** @var User $user */
    $user = $prepare();
    $token = recoveredToken($user);
    travel($minutes)->minutes();
    $state = fn (): array => [DB::table('activation_tokens')->get()->toArray(), DB::table('audit_entries')->count(), $user->refresh()->getAttributes()];
    $before = $state();

    expect(fn () => app(IssueActivationLink::class)($user->id, AuditActor::system()))
        ->toThrow(fn (ApiException $exception) => expect($exception->error)->toBe(ErrorCode::UserAlreadyActivated));

    expect($state())->toEqual($before)->and(activateWith($token))->toBe($result);
})->with([
    'activado antes' => [fn (): User => administrator()],
    'nunca activado' => [fn (): User => User::factory()->platformAdministrator()->create()],
])->with(['pendiente' => [14, 204], 'vencida' => [15, 422]]);

it('un alta tampoco la reemplaza si la persona deja de administrar la plataforma', function (): void {
    $user = administrator();
    recoveredToken($user);
    PlatformAdministrator::query()->whereKey($user->id)->update(['user_id' => User::factory()->withPassword()->create()->id]);
    expect($user->isPlatformAdministrator())->toBeFalse();

    expect(fn () => app(IssueActivationLink::class)($user->id, AuditActor::system()))
        ->toThrow(fn (ApiException $exception) => expect($exception->error)->toBe(ErrorCode::UserAlreadyActivated));
});

it('la consola puede repetir una recuperación vencida', function (): void {
    $user = administrator();
    recoveredToken($user);
    travel(15)->minutes();

    expect(activateWith(recoveredToken($user)))->toBe(204);
});

it('desactivar y reactivar con una consulta masiva invalida la recuperación', function (): void {
    $user = administrator();
    $token = recoveredToken($user);
    User::query()->update(['status' => Status::Inactive]);
    User::query()->update(['status' => Status::Active]);

    expect(activateWith($token))->toBe(422)->and(activateWith(recoveredToken($user)))->toBe(204);
});

it('no cambia nada si no se confirma', function (): void {
    $user = administrator();

    recoverCommand()->expectsConfirmation('¿Quieres continuar?', 'no')->doesntExpectOutputToContain('#token=')->assertFailed();

    nothingChanged($user);
});

it('no se ejecuta sin una persona que confirme', function (): void {
    $user = administrator();

    $code = Artisan::call('sentinel:recover-platform-admin', ['--email' => $user->email, '--no-interaction' => true]);
    $output = Artisan::output();

    expect($code)->toBe(1)
        ->and($output)->toContain('terminal interactiva')
        ->and($output)->not->toContain('#token=');
    nothingChanged($user);
});

it('solo acepta a un administrador de plataforma existente', function (string $email): void {
    $user = User::factory()->withPassword()->create(['email' => 'persona@example.com']);

    recoverCommand(['--email' => $email])
        ->expectsOutputToContain('Ningún administrador de plataforma tiene ese correo.')
        ->assertFailed();

    nothingChanged($user);
    expect(PlatformAdministrator::query()->count())->toBe(0)->and(User::query()->count())->toBe(1);
})->with(['persona@example.com', 'nadie@example.com', '']);

it('la operación comprueba por sí misma que la cuenta administra la plataforma', function (): void {
    $user = User::factory()->withPassword()->create();

    expect(app(RecoverPlatformAdministrator::class)($user->id))->toBeNull()
        ->and(app(RecoverPlatformAdministrator::class)((string) Str::ulid()))->toBeNull();
    nothingChanged($user);
});

it('deshace todo si no se puede auditar', function (): void {
    $user = administrator(Status::Inactive);
    app()->bind(AuditTrail::class, fn (): AuditTrail => new class implements AuditTrail
    {
        public function record(AuditEvent $event): void
        {
            throw new RuntimeException('sin auditoría');
        }
    });

    expect(fn () => recoverCommand()->expectsConfirmation('¿Quieres continuar?', 'yes')->run())->toThrow(RuntimeException::class, 'sin auditoría');

    nothingChanged($user);
    expect($user->status)->toBe(Status::Inactive);
});

it('ninguna ruta de la API permite iniciar una recuperación', function (): void {
    $routes = array_map(fn (Route $route): string => $route->uri(), Routes::getRoutes()->getRoutes());

    expect(array_values(array_filter($routes, fn (string $uri): bool => preg_match('/recover|reset|forgot|password/i', $uri) === 1)))->toBe([]);
});
