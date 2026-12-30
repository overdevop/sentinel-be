<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\QueueProbe;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

#[Signature('sentinel:check-queue {--seconds=0 : Duración del job} {--wait=15 : Espera máxima, en segundos}')]
#[Description('Envía un job de prueba y espera a que un worker lo procese')]
final class CheckQueue extends Command
{
    public function handle(): int
    {
        $key = 'queue-probe:'.Str::ulid();
        QueueProbe::dispatch($key, (int) $this->option('seconds'));

        for ($i = (int) $this->option('wait') * 5; $i > 0; $i--) {
            if (Cache::pull($key) === true) {
                $this->line('El worker procesó el job.');

                return self::SUCCESS;
            }

            Sleep::for(200)->milliseconds();
        }

        $this->error('Ningún worker procesó el job a tiempo.');

        return self::FAILURE;
    }
}
