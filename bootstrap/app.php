<?php

declare(strict_types=1);

use App\Http\Errors\ApiException;
use App\Http\Errors\DatabaseErrorReporter;
use App\Http\Errors\ErrorRenderer;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\PreventCaching;
use App\Http\Middleware\RequireCsrfToken;
use App\Modules\Identity\Http\AuthorizeAccess;
use App\Modules\Identity\Http\DenyUndeclaredAccess;
use App\Modules\Identity\Http\LimitSessionDuration;
use App\Modules\Identity\Http\ResolveOrganization;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\View\Middleware\ShareErrorsFromSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/session.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Va primero para que cualquier error posterior ya tenga identificador.
        $middleware->prepend(AssignRequestId::class);
        $middleware->append(PreventCaching::class);

        $middleware->statefulApi();
        $middleware->web(
            append: [LimitSessionDuration::class, DenyUndeclaredAccess::class],
            remove: ShareErrorsFromSession::class,
            replace: [PreventRequestForgery::class => RequireCsrfToken::class],
        );
        $middleware->api(append: [LimitSessionDuration::class, DenyUndeclaredAccess::class]);
        // Laravel adelanta la autenticación: la sesión vencida debe terminar antes.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, LimitSessionDuration::class);

        // La organización y el permiso se comprueban antes de buscar los modelos de la ruta. Las rutas usan la clase Access.
        $middleware->alias(['organization' => ResolveOrganization::class, 'access' => AuthorizeAccess::class]);
        $middleware->appendToPriorityList(AuthenticatesRequests::class, ResolveOrganization::class);
        $middleware->appendToPriorityList(ResolveOrganization::class, AuthorizeAccess::class);

        // Sin sesión se responde 401: no hay una página a la que redirigir.
        $middleware->redirectGuestsTo(null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Este servicio solo expone una API: nunca responde errores en HTML.
        $exceptions->shouldRenderJsonWhen(fn (): bool => true);
        $exceptions->render(fn (Throwable $exception) => ErrorRenderer::render($exception));

        // Los errores previstos por el contrato no son fallos de la aplicación.
        $exceptions->dontReport(ApiException::class);
        $exceptions->report(function (QueryException $exception): false {
            DatabaseErrorReporter::report($exception);

            return false;
        });
    })->create();
