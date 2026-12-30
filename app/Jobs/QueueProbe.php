<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

/** Job de comprobación de sentinel:check-queue. No usa datos de ninguna organización. */
final class QueueProbe implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $key, private readonly int $seconds) {}

    public function handle(): void
    {
        Sleep::for($this->seconds)->seconds();
        Cache::put($this->key, true, 60);
    }
}
