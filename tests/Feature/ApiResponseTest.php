<?php

declare(strict_types=1);

use App\Http\Responses\ApiResponse;
use App\Http\Responses\Freshness;
use App\Http\Responses\FreshnessState;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;

it('responde un objeto con fechas en UTC y conserva los valores desconocidos', function (): void {
    $response = ApiResponse::item([
        'createdAt' => CarbonImmutable::parse('2026-01-15 09:00:00', 'America/Santiago'),
        'nested' => ['at' => CarbonImmutable::parse('2026-01-15 12:00:00', 'UTC')],
        'activatedAt' => null,
        'ratio' => 1.0,
    ], 201);

    expect($response->getStatusCode())->toBe(201)
        ->and($response->getContent())->toBe(
            '{"data":{"createdAt":"2026-01-15T12:00:00Z","nested":{"at":"2026-01-15T12:00:00Z"},"activatedAt":null,"ratio":1.0},"meta":{}}'
        );
});

it('incluye la vigencia de los datos sincronizados', function (): void {
    $response = ApiResponse::item(['id' => 'a'], freshness: new Freshness(FreshnessState::NeverSynced));

    expect($response->getContent())->toBe(
        '{"data":{"id":"a"},"meta":{"freshness":{"state":"never_synced","lastSuccessfulSyncAt":null,"observedAt":null}}}'
    );
});

it('pagina con cursor', function (): void {
    $present = fn (array $row): array => ['id' => $row['id']];
    $rows = [['id' => 1, 'interno' => 'x'], ['id' => 2, 'interno' => 'x'], ['id' => 3, 'interno' => 'x']];

    $first = ApiResponse::page(new CursorPaginator($rows, 2, null, ['parameters' => ['id']]), $present)->getData(true);
    $last = ApiResponse::page(new CursorPaginator([], 2, new Cursor(['id' => 3]), ['parameters' => ['id']]), $present)->getContent();

    expect($first)->toMatchArray(['data' => [['id' => 1], ['id' => 2]]])
        ->and($first['meta']['hasMore'])->toBeTrue()
        ->and($first['meta']['nextCursor'])->toBeString()
        ->and($last)->toBe('{"data":[],"meta":{"nextCursor":null,"hasMore":false}}');
});
