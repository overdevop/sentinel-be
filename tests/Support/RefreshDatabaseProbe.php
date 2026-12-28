<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Prueba destructiva que TestDatabaseProtectionTest ejecuta en otro proceso. No forma parte de la suite. */
final class RefreshDatabaseProbe extends TestCase
{
    use RefreshDatabase;

    public function test_recreates_the_database(): void
    {
        self::assertTrue(Schema::hasTable('failed_jobs'));
        self::assertFalse(Schema::hasTable('datos'));
    }
}
