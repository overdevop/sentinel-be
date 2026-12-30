<?php

declare(strict_types=1);

use App\Jobs\QueueProbe;
use App\Providers\HorizonServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Console\Scheduling\ScheduleRunCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Laravel\Horizon\RedisQueue;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

use function Pest\Laravel\travel;
use function Pest\Laravel\travelTo;

uses(RefreshDatabase::class);

it('procesa con Horizon el job de comprobación', function (): void {
    dispatch(new QueueProbe('comprobacion', 0))->beforeCommit();
    expect(Cache::has('comprobacion'))->toBeFalse()
        ->and(app('queue')->connection())->toBeInstanceOf(RedisQueue::class);

    Artisan::call('queue:work', ['--once' => true]);

    expect(Cache::get('comprobacion'))->toBeTrue();
});

it('Horizon atiende la cola configurada', function (): void {
    $queue = config()->string('queue.connections.redis.queue');

    expect($queue)->not->toBe('default')
        ->and(config('horizon.defaults.general.queue'))->toBe([$queue])
        ->and(config('horizon.waits'))->toBe(['redis:'.$queue => 60]);
});

it('avisa si ningún worker procesa el job', function (): void {
    Sleep::fake();

    expect(Artisan::call('sentinel:check-queue', ['--wait' => 1]))->toBe(1);
});

it('ejecuta una tarea una sola vez por minuto, aunque haya dos schedulers', function (): void {
    travelTo(now()->startOfMinute());
    $name = 'tarea-de-prueba-'.bin2hex(random_bytes(4));
    $runs = 0;
    // Cada servidor tiene su propio proceso y, por tanto, su propia instancia.
    $runScheduler = function () use ($name, &$runs): void {
        app()->forgetInstance(Schedule::class);
        app(Schedule::class)->call(function () use (&$runs): void {
            $runs++;
        })->name($name)->everyMinute()->onOneServer();
        $command = new ScheduleRunCommand;
        $command->setLaravel(app());
        $command->run(new ArrayInput([]), new NullOutput);
    };

    $runScheduler();
    $runScheduler();
    expect($runs)->toBe(1);

    travel(1)->minutes();
    $runScheduler();
    expect($runs)->toBe(2);
});

it('deja margen para que un job termine antes de repetirse', function (): void {
    expect(config()->integer('horizon.defaults.general.timeout'))->toBeLessThan(config()->integer('queue.connections.redis.retry_after'))
        ->and(app()->getProvider(HorizonServiceProvider::class))->not->toBeNull();
});
