<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Identity\Contracts\MissingOrganizationContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Job sin organización: anota si pudo consultar datos de alguna. */
final class UnscopedNoteJob implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $key) {}

    public function handle(): void
    {
        try {
            OrganizationNote::query()->count();
            Cache::put($this->key, 'con acceso', 60);
        } catch (MissingOrganizationContext) {
            Cache::put($this->key, 'sin contexto', 60);
        }
    }
}
