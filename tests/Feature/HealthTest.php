<?php

declare(strict_types=1);

use Tests\Support\Browser;

it('responde sin autenticación como indica el contrato', function (): void {
    /** @var array{value: array<string, mixed>} $example */
    $example = json_decode((string) file_get_contents(base_path('docs/fixtures/health.json')), true);

    $response = (new Browser)->get('/api/v1/health')->assertOk();

    expect($response->json())->toBe($example['value'])
        ->and($response->headers->getCookies())->toBe([])
        ->and($response->headers->has('X-Powered-By'))->toBeFalse();
});
