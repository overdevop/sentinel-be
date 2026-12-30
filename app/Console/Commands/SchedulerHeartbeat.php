<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

#[Signature('sentinel:scheduler-heartbeat {--check : Falla si no hubo actividad en los últimos 3 minutos}')]
#[Description('Registra o comprueba la actividad del scheduler')]
final class SchedulerHeartbeat extends Command
{
    private const string KEY = 'scheduler-heartbeat';

    public function handle(): int
    {
        if (! $this->option('check')) {
            Cache::put(self::KEY, true, now()->addMinutes(3));

            return self::SUCCESS;
        }

        if (Cache::has(self::KEY)) {
            return self::SUCCESS;
        }

        $this->error('El scheduler no registra actividad.');

        return self::FAILURE;
    }
}
