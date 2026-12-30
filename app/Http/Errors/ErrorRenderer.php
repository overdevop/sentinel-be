<?php

declare(strict_types=1);

namespace App\Http\Errors;

use App\Http\Middleware\AssignRequestId;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use PDOException;
use RedisException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Convierte cualquier excepción al formato de error del contrato.
 *
 * El mensaje de la excepción nunca se expone, tampoco con APP_DEBUG: puede contener SQL o secretos.
 */
final class ErrorRenderer
{
    /** Encabezados que forman parte del protocolo y se conservan. */
    private const array SAFE_HEADERS = ['Allow', 'Retry-After'];

    /** Códigos de MariaDB cuando el servidor no responde. */
    private const array CONNECTION_ERRORS = [2002, 2003, 2006, 2013];

    public static function render(Throwable $exception): ?JsonResponse
    {
        if ($exception instanceof HttpResponseException) {
            return null;
        }

        $error = self::codeFor($exception);
        $headers = self::headersOf($exception);
        $details = match (true) {
            $exception instanceof ApiException => $exception->details,
            $exception instanceof ValidationException => ['fields' => $exception->errors()],
            $error === ErrorCode::RateLimited && isset($headers['Retry-After']) => ['retryAfterSeconds' => (int) $headers['Retry-After']],
            default => [],
        };

        return new JsonResponse([
            'error' => [
                'code' => $error->value,
                'message' => $error->message(),
                'requestId' => AssignRequestId::current(),
                'details' => (object) $details,
            ],
        ], $error->status(), $headers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function codeFor(Throwable $exception): ErrorCode
    {
        return match (true) {
            $exception instanceof ApiException => $exception->error,
            $exception instanceof ValidationException => ErrorCode::ValidationFailed,
            $exception instanceof AuthenticationException => ErrorCode::Unauthenticated,
            $exception instanceof HttpExceptionInterface => ErrorCode::fromStatus($exception->getStatusCode()),
            self::isUnavailable($exception) => ErrorCode::ServiceUnavailable,
            default => ErrorCode::InternalError,
        };
    }

    /** MariaDB o Redis no responden: es un fallo temporal, no un error de la aplicación. */
    private static function isUnavailable(Throwable $exception): bool
    {
        return $exception instanceof RedisException
            || ($exception instanceof PDOException && in_array($exception->errorInfo[1] ?? null, self::CONNECTION_ERRORS, true));
    }

    /** @return array<string, string> */
    private static function headersOf(Throwable $exception): array
    {
        if (! $exception instanceof HttpExceptionInterface) {
            return [];
        }

        $headers = array_intersect_key($exception->getHeaders(), array_flip(self::SAFE_HEADERS));

        return array_map(static fn (mixed $value): string => is_scalar($value) ? (string) $value : '', $headers);
    }
}
