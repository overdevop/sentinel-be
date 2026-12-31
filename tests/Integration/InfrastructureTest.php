<?php

declare(strict_types=1);

use App\Http\Middleware\AssignRequestId;
use App\Modules\Identity\Contracts\AuditAction;
use App\Modules\Identity\Contracts\AuditActor;
use App\Modules\Identity\Contracts\AuditEvent;
use App\Modules\Identity\Contracts\AuditTrail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Tests\Support\RefreshDatabase;

uses(RefreshDatabase::class);

final class IntegrationProbeJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public function __construct(private readonly string $key) {}

    public function handle(): void
    {
        Cache::put($this->key, 'procesado', 60);
    }
}

final class AuditingJob implements ShouldQueue
{
    use Queueable;

    public function handle(AuditTrail $audit): void
    {
        $audit->record(new AuditEvent(AuditActor::system(), AuditAction::SessionEnded, null, null));
    }
}

final class FailingQueryJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public function __construct(private readonly string $sql) {}

    public function handle(): void
    {
        DB::select($this->sql);
    }
}

it('usa las versiones acordadas de MariaDB y PhpRedis', function (): void {
    expect(DB::selectOne('select version() as version')->version)->toStartWith('12.3.')
        ->and(phpversion('redis'))->toBe('6.4.0')
        ->and(Redis::connection()->client()->info('server')['redis_version'])->toStartWith('8.12.');
});

it('ejecuta y revierte las migraciones desde cero', function (): void {
    expect(Schema::hasTable('failed_jobs'))->toBeTrue()
        ->and(Artisan::call('migrate:rollback', ['--force' => true, '--database' => 'migrations']))->toBe(0)
        ->and(Schema::hasTable('failed_jobs'))->toBeFalse()
        ->and(Artisan::call('migrate', ['--force' => true, '--database' => 'migrations']))->toBe(0)
        ->and(Schema::hasTable('failed_jobs'))->toBeTrue();
});

it('usa UTC, modo estricto y utf8mb4', function (): void {
    $row = DB::selectOne('select @@session.time_zone as zone, @@session.sql_mode as mode, @@character_set_connection as charset');

    expect($row->zone)->toBe('+00:00')
        ->and($row->mode)->toContain('STRICT_TRANS_TABLES')
        ->and($row->charset)->toBe('utf8mb4');
});

it('reconoce una clave duplicada', function (): void {
    $row = ['uuid' => 'a', 'connection' => 'redis', 'queue' => 'default', 'payload' => '{}', 'exception' => ''];
    DB::table('failed_jobs')->insert($row);

    expect(fn () => DB::table('failed_jobs')->insert($row))->toThrow(UniqueConstraintViolationException::class);
});

it('guarda en caché y bloquea en Redis', function (): void {
    Cache::put('clave', ['valor' => 1], 60);
    $lock = Cache::lock('bloqueo', 10);

    expect(Cache::get('clave'))->toBe(['valor' => 1])
        ->and($lock->get())->toBeTrue()
        ->and(Cache::lock('bloqueo', 10)->get())->toBeFalse()
        ->and($lock->release())->toBeTrue();
});

it('procesa un job desde la cola de Redis', function (): void {
    dispatch(new IntegrationProbeJob('job'))->beforeCommit();
    expect(Queue::size())->toBe(1);

    Artisan::call('queue:work', ['--once' => true]);

    expect(Cache::get('job'))->toBe('procesado')->and(Queue::size())->toBe(0);
});

it('un job audita con el identificador de la solicitud que lo originó', function (): void {
    $id = AssignRequestId::current();
    dispatch(new AuditingJob)->beforeCommit();
    // El worker es otro proceso: no comparte el contexto de la solicitud.
    Context::flush();

    Artisan::call('queue:work', ['--once' => true]);

    expect(DB::table('audit_entries')->value('correlation_id'))->toBe($id);
});

it('un job fallido no guarda la consulta ni sus valores', function (string $sql): void {
    Queue::push(new FailingQueryJob($sql));
    Artisan::call('queue:work', ['--once' => true, '--tries' => 1]);

    $stored = DB::table('failed_jobs')->value('exception');

    expect($stored)->toBeString()->toContain('SQLSTATE')->toContain('SQL: select')
        ->and($stored)->not->toContain('persona')
        ->and($stored)->not->toContain('no_existe');
})->with([
    'valor literal' => ["select * from no_existe where email = 'persona@example.com'"],
    'tabla dinámica' => ['select * from `persona@example.com`'],
    'consulta mal construida' => ['select * from no_existe where email = persona@example.com'],
]);
