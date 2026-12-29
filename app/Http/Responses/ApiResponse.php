<?php

declare(strict_types=1);

namespace App\Http\Responses;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Http\JsonResponse;

/**
 * Respuestas correctas del contrato: `data` y `meta`.
 *
 * Quien llama define las claves en camelCase. Las fechas se convierten a ISO 8601 en UTC y los valores
 * desconocidos se conservan como null.
 */
final class ApiResponse
{
    /** @param  array<string, mixed>  $data */
    public static function item(array $data, int $status = 200, ?Freshness $freshness = null): JsonResponse
    {
        return self::json($data, self::freshnessMeta($freshness), $status);
    }

    /**
     * @template T
     *
     * @param  CursorPaginator<int, T>  $page
     * @param  callable(T): array<string, mixed>  $present
     */
    public static function page(CursorPaginator $page, callable $present, ?Freshness $freshness = null): JsonResponse
    {
        $next = $page->nextCursor()?->encode();

        return self::json(array_map($present, array_values($page->items())), [
            'nextCursor' => $next,
            'hasMore' => $next !== null,
            ...self::freshnessMeta($freshness),
        ]);
    }

    /** @return array<string, mixed> */
    private static function freshnessMeta(?Freshness $freshness): array
    {
        return $freshness === null ? [] : ['freshness' => [
            'state' => $freshness->state,
            'lastSuccessfulSyncAt' => $freshness->lastSuccessfulSyncAt,
            'observedAt' => $freshness->observedAt,
        ]];
    }

    /**
     * @param  array<mixed>  $data
     * @param  array<string, mixed>  $meta
     */
    private static function json(array $data, array $meta, int $status = 200): JsonResponse
    {
        return new JsonResponse(
            ['data' => self::normalize($data), 'meta' => (object) self::normalize($meta)],
            $status,
            options: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION,
        );
    }

    /**
     * @param  array<mixed>  $values
     * @return array<mixed>
     */
    private static function normalize(array $values): array
    {
        return array_map(static fn (mixed $value): mixed => match (true) {
            is_array($value) => self::normalize($value),
            $value instanceof DateTimeInterface => DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s\Z'),
            default => $value,
        }, $values);
    }
}
