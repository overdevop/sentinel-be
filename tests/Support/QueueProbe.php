<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Usa caché, bloqueos y un worker. ServiceIsolationTest la ejecuta en otro proceso; no es parte de la suite. */
final class QueueProbe extends TestCase
{
    use RefreshDatabase;

    public function test_uses_every_redis_service(): void
    {
        Cache::put('clave-ajena', 'sobrescrita', 60);
        self::assertTrue(Cache::lock('bloqueo', 5)->get());
        self::assertSame(0, Artisan::call('queue:work', ['--once' => true, '--queue' => 'default,sentinel-testing']));
        Cache::flush();
    }
}
