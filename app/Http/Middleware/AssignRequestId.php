<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Identifica cada solicitud. Laravel añade el contexto a los registros y a los jobs que se originan.
 *
 * No se acepta un identificador externo, para que nadie pueda falsear la correlación.
 */
final class AssignRequestId
{
    private const string KEY = 'requestId';

    public function handle(Request $request, Closure $next): Response
    {
        Context::add(self::KEY, self::generate());

        /** @var Response $response */
        $response = $next($request);
        $response->headers->set('X-Request-Id', self::current());

        return $response;
    }

    public static function current(): string
    {
        $id = Context::get(self::KEY);

        if (! is_string($id)) {
            $id = self::generate();
            Context::add(self::KEY, $id);
        }

        return $id;
    }

    private static function generate(): string
    {
        return strtolower((string) Str::ulid());
    }
}
