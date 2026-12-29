<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\OrganizationContext;
use App\Modules\Identity\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\Support\OrganizationNote;
use Tests\Support\OrganizationNoteJob;
use Tests\Support\UnscopedNoteJob;

uses(RefreshDatabase::class);

it('no conserva la organización entre jobs de un mismo worker, tampoco si uno falla', function (): void {
    [$a, $b] = [Organization::factory()->create(), Organization::factory()->create()];
    $key = 'sin-organizacion-'.bin2hex(random_bytes(4));

    dispatch(new OrganizationNoteJob($a->id, 'uno'))->beforeCommit();
    dispatch(new UnscopedNoteJob("{$key}-1"))->beforeCommit();
    dispatch(new OrganizationNoteJob($a->id, 'dos', fails: true))->beforeCommit();
    dispatch(new UnscopedNoteJob("{$key}-2"))->beforeCommit();
    dispatch(new OrganizationNoteJob($b->id, 'tres'))->beforeCommit();

    // Un solo proceso, como en producción.
    Artisan::call('queue:work', ['--stop-when-empty' => true, '--tries' => 1]);

    $notes = fn (Organization $organization): array => app(OrganizationContext::class)
        ->run($organization->id, fn (): array => OrganizationNote::query()->orderBy('id')->pluck('text')->all());

    expect(Queue::size())->toBe(0)
        ->and($notes($a))->toBe(['uno:0', 'dos:1'])
        ->and($notes($b))->toBe(['tres:0'])
        ->and([Cache::get("{$key}-1"), Cache::get("{$key}-2")])->toBe(['sin contexto', 'sin contexto']);
});
