<?php

declare(strict_types=1);

use App\Http\Errors\ApiException;
use App\Http\Errors\DatabaseErrorReporter;
use App\Http\Errors\ErrorRenderer;
use App\Http\Middleware\AssignRequestId;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Va primero para que cualquier error posterior ya tenga identificador.
        $middleware->prepend(AssignRequestId::class);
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
