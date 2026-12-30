<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Tests\Support\Browser;

/** Puerto local sin ningún servicio. */
const CLOSED_PORT = '1';

function breakDependencies(bool $database, bool $redis): void
{
    if ($database) {
        config(['database.connections.mariadb.port' => CLOSED_PORT]);
        DB::purge('mariadb');
    }

    if ($redis) {
        config(['database.redis.default.port' => CLOSED_PORT, 'database.redis.cache.port' => CLOSED_PORT]);
        app()->forgetInstance('redis');
        Redis::clearResolvedInstance('redis');
    }
}

it('confirma que MariaDB y Redis responden', function (): void {
    expect(Artisan::call('sentinel:check-dependencies'))->toBe(0)
        ->and(Artisan::output())->toContain('MariaDB: responde')->toContain('Redis: responde');
});

it('falla si una dependencia no responde, sin revelar su dirección', function (bool $database, bool $redis, string $expected): void {
    breakDependencies($database, $redis);

    expect(Artisan::call('sentinel:check-dependencies'))->toBe(1);

    $output = Artisan::output();
    expect($output)->toContain($expected)->and(str_contains($output, '127.0.0.1'))->toBeFalse();
})->with([
    'MariaDB' => [true, false, 'MariaDB: no responde'],
    'Redis' => [false, true, 'Redis: no responde'],
]);

it('sigue viva aunque MariaDB y Redis no respondan', function (): void {
    breakDependencies(true, true);

    (new Browser)->get('/api/v1/health')->assertOk();
});
