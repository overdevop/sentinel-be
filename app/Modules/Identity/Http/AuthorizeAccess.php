<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Http\Errors\ApiException;
use App\Http\Errors\ErrorCode;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\AccessPolicy;
use App\Modules\Identity\Contracts\Permission;
use App\Modules\Identity\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Comprueba el acceso que declara la ruta. Se usa mediante la clase Access. */
final class AuthorizeAccess
{
    public function handle(Request $request, Closure $next, string $access): Response
    {
        $allowed = match ($access) {
            Access::PUBLIC => true,
            Access::USER => $request->user() instanceof User,
            Access::PLATFORM => $request->user() instanceof User && $request->user()->isPlatformAdministrator(),
            default => app(AccessPolicy::class)->allows(Permission::from($access)),
        };

        return $allowed ? $next($request) : throw new ApiException(ErrorCode::Forbidden);
    }
}
