<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Http\Errors\ApiException;
use App\Http\Errors\ErrorCode;
use App\Modules\Identity\Contracts\Access;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;

/**
 * Deniega toda ruta que no compruebe un acceso de la clase Access.
 *
 * Se ejecuta al elegir la ruta y no como middleware, porque una ruta puede quedar fuera de los grupos o excluirlo.
 */
final readonly class DenyUndeclaredAccess
{
    /** Rutas de paquetes, que no pueden declararlo. */
    private const array PUBLIC_ROUTES = ['sanctum.csrf-cookie'];

    public function __construct(private Router $router) {}

    public function handle(RouteMatched $event): void
    {
        if ($this->accessOf($event->route) === null) {
            throw new ApiException(ErrorCode::Forbidden);
        }
    }

    /** Acceso que se comprobará al ejecutar la ruta, o null si no se comprueba ninguno. */
    public function accessOf(Route $route): ?string
    {
        if (in_array($route->getName(), self::PUBLIC_ROUTES, true)) {
            return Access::PUBLIC;
        }

        // Los middleware efectivos: sin los que la ruta excluye.
        foreach ($this->router->gatherRouteMiddleware($route) as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, AuthorizeAccess::class.':')) {
                return substr($middleware, strlen(AuthorizeAccess::class.':'));
            }
        }

        return null;
    }
}
