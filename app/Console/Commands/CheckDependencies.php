<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

/** Comprobación interna para los healthchecks. No se expone por HTTP ni muestra direcciones o credenciales. */
#[Signature('sentinel:check-dependencies')]
#[Description('Comprueba que MariaDB y Redis responden')]
final class CheckDependencies extends Command
{
    public function handle(): int
    {
        $results = [
            $this->check('MariaDB', fn () => DB::select('select 1')),
            $this->check('Redis', fn () => Redis::connection()->command('ping')),
        ];

        return in_array(false, $results, true) ? self::FAILURE : self::SUCCESS;
    }

    private function check(string $service, callable $probe): bool
    {
        try {
            $probe();
            $this->line("{$service}: responde");

            return true;
        } catch (Throwable) {
            $this->error("{$service}: no responde");

            return false;
        }
    }
}
