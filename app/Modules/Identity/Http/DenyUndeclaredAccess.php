<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Http\Errors\ApiException;
use App\Http\Errors\ErrorCode;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/** Deniega toda ruta que no declare su acceso con la clase Access. */
final class DenyUndeclaredAccess
{
    /** Rutas de paquetes, que no pueden declararlo. */
    private const array PUBLIC_ROUTES = ['sanctum.csrf-cookie'];

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();

        if (! $route instanceof Route || self::accessOf($route) === null) {
            throw new ApiException(ErrorCode::Forbidden);
        }

        return $next($request);
    }

    /** Acceso declarado, o null si falta. */
    public static function accessOf(Route $route): ?string
    {
        if (in_array($route->getName(), self::PUBLIC_ROUTES, true)) {
            return 'public';
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'access:')) {
                return substr($middleware, strlen('access:'));
            }
        }

        return null;
    }
}
