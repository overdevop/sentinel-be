<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Http\Errors\ApiException;
use App\Http\Errors\ErrorCode;
use App\Modules\Identity\Console\CreatePlatformAdministrator;
use App\Modules\Identity\Console\RecoverPlatformAdministrator;
use App\Modules\Identity\Contracts\AuditActor;
use App\Modules\Identity\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\OrganizationContext;
use App\Modules\Identity\Contracts\ProjectAccess;
use App\Modules\Identity\Http\DenyUndeclaredAccess;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AuditTrail::class, DatabaseAuditTrail::class);
        // Una instancia por solicitud o job: Laravel la descarta entre uno y otro.
        $this->app->scoped(OrganizationContext::class);
        $this->app->scoped(CurrentMembership::class);
        // En una ruta con sesión, quien hace la solicitud. Los comandos y los jobs indican su actor de forma explícita.
        $this->app->bind(AuditActor::class, function (): AuditActor {
            $user = Auth::user();

            return $user instanceof User ? AuditActor::user($user->id) : throw new ApiException(ErrorCode::Unauthenticated);
        });
        $this->app->bind(ProjectAccess::class, NoProjectAccess::class);
    }

    public function boot(): void
    {
        $this->commands([CreatePlatformAdministrator::class, RecoverPlatformAdministrator::class]);
        Bus::pipeThrough([RunInOrganization::class]);
        Event::listen(RouteMatched::class, DenyUndeclaredAccess::class);

        // Una cuenta desactivada o sin activar no existe para la autenticación. Como la cuenta se consulta en cada
        // solicitud, desactivarla también termina sus sesiones abiertas.
        Auth::provider('active-users', fn (Application $app): EloquentUserProvider => (new EloquentUserProvider($app->make('hash'), User::class))
            ->withQuery(fn (Builder $query) => $query->where('status', Status::Active)->whereNotNull('password')));

        RateLimiter::for('activation', fn (Request $request): Limit => Limit::perMinute(10)->by('ip:'.$request->ip()));
        RateLimiter::for('login', function (Request $request): array {
            $email = $request->input('email');
            $email = is_string($email) ? User::normalizeEmail($email) : '';

            return [
                Limit::perMinute(20)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('email:'.$request->ip().'|'.$email),
            ];
        });
    }
}
