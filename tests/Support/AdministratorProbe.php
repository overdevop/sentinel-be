<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Identity\Actions\CreateFirstPlatformAdministrator;
use Illuminate\Support\Facades\Facade;
use Tests\TestCase;

/** Crea un administrador. PlatformAdministratorRaceTest la ejecuta en varios procesos a la vez; no es parte de la suite. */
final class AdministratorProbe extends TestCase
{
    public function test_creates_the_administrator(): void
    {
        // El coste real alarga la transacción, para que los procesos coincidan.
        config([
            'hashing.argon' => ['memory' => 65536, 'time' => 4, 'threads' => 1, 'verify' => true],
            // Cada proceso de prueba usa otro prefijo. Aquí comparten el de la prueba que los inicia, como en un servidor.
            'database.redis.options.prefix' => (string) getenv('PROBE_PREFIX'),
        ]);
        app()->forgetInstance('redis');
        app()->forgetInstance('cache');
        Facade::clearResolvedInstances();
        $start = (float) getenv('PROBE_START');
        self::assertGreaterThan(microtime(true), $start, 'El proceso arrancó tarde y no coincidió con los demás.');
        time_sleep_until($start);

        $user = app(CreateFirstPlatformAdministrator::class)('Demo', 'proceso.'.getenv('PROBE_NUMBER').'@example.com', 'frase de prueba ficticia');
        fwrite(STDOUT, $user === null ? '[rechazado]' : '[creado]');
    }
}
