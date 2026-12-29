<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

/**
 * Exige el token CSRF en toda escritura, como indica el contrato.
 *
 * Laravel 13 lo omite si el encabezado Sec-Fetch-Site indica el mismo origen, y también durante las pruebas.
 */
final class RequireCsrfToken extends PreventRequestForgery
{
    protected function hasValidOrigin($request): bool
    {
        return false;
    }

    protected function runningUnitTests(): bool
    {
        return false;
    }
}
