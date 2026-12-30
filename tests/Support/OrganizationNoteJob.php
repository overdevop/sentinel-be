<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Identity\Contracts\OrganizationJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/** Crea una nota en su organización y, si se indica, falla después. */
final class OrganizationNoteJob implements OrganizationJob, ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $organization, private readonly string $text, private readonly bool $fails = false) {}

    public function organizationId(): string
    {
        return $this->organization;
    }

    public function handle(): void
    {
        OrganizationNote::query()->create(['text' => $this->text.':'.OrganizationNote::query()->count()]);

        if ($this->fails) {
            throw new RuntimeException('Fallo previsto por la prueba.');
        }
    }
}
