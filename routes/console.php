<?php

declare(strict_types=1);

use App\Console\Commands\SchedulerHeartbeat;
use Illuminate\Support\Facades\Schedule;

// Toda tarea usa onOneServer(): si por error hay dos schedulers, se ejecuta una sola vez.
Schedule::command(SchedulerHeartbeat::class)->everyMinute()->onOneServer();
