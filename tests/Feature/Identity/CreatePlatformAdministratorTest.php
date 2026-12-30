<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\PasswordPolicy;
use App\Modules\Identity\Contracts\AuditEvent;
use App\Modules\Identity\Contracts\AuditTrail;
use App\Modules\Identity\Models\PlatformAdministrator;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;
use Tests\Support\Browser;

use function Pest\Laravel\artisan;

uses(RefreshDatabase::class);

const VALID_PASSWORD = 'frase de prueba ficticia';

/**
 * Ejecuta el comando con la contraseña en un archivo, como en un despliegue automatizado.
 *
 * @param  array<string, string>  $options
 * @return array{int, string} código de salida y lo que muestra
 */
function createAdministrator(string $content = VALID_PASSWORD, array $options = []): array
{
    $file = (string) tempnam(sys_get_temp_dir(), 'sentinel');
    file_put_contents($file, $content);

    try {
        $code = Artisan::call('sentinel:create-platform-admin', [
            '--name' => 'Persona Demo', '--email' => 'plataforma@example.com', '--password-file' => $file, '--no-interaction' => true, ...$options,
        ]);

        return [$code, Artisan::output()];
    } finally {
        unlink($file);
    }
}

/** @param array<string, string> $options */
function interactiveCommand(array $options = []): PendingCommand
{
    $command = artisan('sentinel:create-platform-admin', $options);

    return $command instanceof PendingCommand ? $command : throw new LogicException('El comando se ejecutó sin esperar las respuestas.');
}

function nobodyWasCreated(): void
{
    expect([User::query()->count(), PlatformAdministrator::query()->count(), DB::table('audit_entries')->count()])->toBe([0, 0, 0]);
}

it('una instalación nueva no tiene cuentas', function (): void {
    nobodyWasCreated();
});

it('crea el primer administrador, que puede iniciar sesión, y lo audita', function (): void {
    [$code, $output] = createAdministrator(VALID_PASSWORD."\n", ['--email' => ' Plataforma@Example.com ']);

    $user = User::query()->sole();
    expect($code)->toBe(0)
        ->and($user->email)->toBe('plataforma@example.com')
        ->and($user->isPlatformAdministrator())->toBeTrue()
        ->and($user->memberships()->count())->toBe(0)
        ->and($user->password)->toStartWith('$argon2id$')
        ->and($output)->not->toContain(VALID_PASSWORD);

    $entry = (array) DB::table('audit_entries')->sole();
    expect($entry)->toMatchArray([
        'action' => 'platform_administrator.created', 'actor_type' => 'console', 'actor_id' => null,
        'entity_type' => 'user', 'entity_id' => $user->id, 'organization_id' => null, 'metadata' => '{}',
    ]);

    (new Browser)->login('plataforma@example.com', VALID_PASSWORD)->assertNoContent();
});

it('conserva los espacios del principio y del final', function (): void {
    [$code] = createAdministrator('  '.VALID_PASSWORD.'  ');

    expect($code)->toBe(0);
    (new Browser)->login('plataforma@example.com', VALID_PASSWORD)->assertUnprocessable();
    (new Browser)->login('plataforma@example.com', '  '.VALID_PASSWORD.'  ')->assertNoContent();
});

it('cifra también una contraseña con forma de hash', function (): void {
    $password = Hash::make('otra');

    expect(createAdministrator($password)[0])->toBe(0);
    (new Browser)->login('plataforma@example.com', 'otra')->assertUnprocessable();
    (new Browser)->login('plataforma@example.com', $password)->assertNoContent();
});

it('pide los datos y la contraseña dos veces si no se indican', function (): void {
    interactiveCommand()
        ->expectsQuestion('Nombre', 'Persona Demo')
        ->expectsQuestion('Correo', 'plataforma@example.com')
        ->expectsQuestion('Contraseña (entre 15 y 128 caracteres)', VALID_PASSWORD)
        ->expectsQuestion('Repite la contraseña', VALID_PASSWORD)
        ->doesntExpectOutputToContain(VALID_PASSWORD)
        ->assertSuccessful();

    expect(PlatformAdministrator::query()->count())->toBe(1);
});

it('no crea la cuenta si la contraseña repetida no coincide', function (): void {
    interactiveCommand(['--name' => 'Persona Demo', '--email' => 'plataforma@example.com'])
        ->expectsQuestion('Contraseña (entre 15 y 128 caracteres)', VALID_PASSWORD)
        ->expectsQuestion('Repite la contraseña', VALID_PASSWORD.'!')
        ->assertFailed();

    nobodyWasCreated();
});

it('se niega si ya existe un administrador de plataforma, también inactivo', function (Status $status): void {
    User::factory()->platformAdministrator()->create(['status' => $status]);

    [$code, $output] = createAdministrator();

    expect($code)->toBe(1)
        ->and($output)->toContain('Ya existe un administrador de plataforma.')
        ->and(User::query()->count())->toBe(1);
})->with([[Status::Active], [Status::Inactive]]);

it('no promueve una cuenta existente', function (): void {
    User::factory()->create(['email' => 'plataforma@example.com']);

    [$code] = createAdministrator();

    expect($code)->toBe(1)->and(PlatformAdministrator::query()->count())->toBe(0);
});

it('aplica la política de contraseñas sin mostrar la rechazada', function (string $password): void {
    [$code, $output] = createAdministrator($password);

    expect($code)->toBe(1);
    nobodyWasCreated();

    if ($password !== '') {
        expect($output)->not->toContain($password);
    }
})->with([
    'vacía' => [''],
    '14 caracteres' => [str_repeat('ñ', 14)],
    '129 caracteres' => [str_repeat('ñ', 129)],
    'solo espacios' => [str_repeat(' ', 20)],
    'solo espacios de no separación' => [str_repeat("\u{A0}", 20)],
    'muy larga' => [str_repeat('x', 5000)],
    'común' => ['Californication'],
    'secuencia común' => ['123456789012345'],
    'dos líneas' => ["frase de prueba\nficticia"],
    'texto no válido' => ["frase de prueba \xff\xfe"],
]);

it('admite los límites de longitud, contados en caracteres', function (int $length): void {
    expect((new PasswordPolicy)->problem(str_repeat('ñ', $length)))->toBeNull();
})->with([15, 128]);

it('rechaza datos no válidos o incompletos sin preguntar', function (array $options): void {
    /** @var array<string, string> $options */
    [$code] = createAdministrator(options: $options);

    expect($code)->toBe(1);
    nobodyWasCreated();
})->with([
    'sin nombre' => [['--name' => ' ']],
    'nombre largo' => [['--name' => str_repeat('a', 121)]],
    'correo no válido' => [['--email' => 'no-es-un-correo']],
    'archivo inexistente' => [['--password-file' => '/no/existe']],
]);

it('no admite la contraseña como argumento', function (): void {
    $definition = Artisan::all()['sentinel:create-platform-admin']->getDefinition();

    expect($definition->getArguments())->toBe([])
        ->and($definition->hasOption('password'))->toBeFalse();
});

it('falla sin crear la cuenta si no se puede auditar', function (): void {
    app()->bind(AuditTrail::class, fn () => new class implements AuditTrail
    {
        public function record(AuditEvent $event): void
        {
            throw new RuntimeException('sin auditoría');
        }
    });

    expect(fn () => createAdministrator())->toThrow(RuntimeException::class, 'sin auditoría');

    nobodyWasCreated();
});
