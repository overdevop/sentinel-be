<?php

declare(strict_types=1);

use function Pest\Laravel\call;

it('no permite leer la API desde otro origen', function (string $method, string $uri): void {
    $response = call($method, $uri, server: [
        'HTTP_ORIGIN' => 'http://otro.example',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
    ]);

    $headers = array_filter(
        array_keys($response->headers->all()),
        fn (string $name): bool => str_starts_with($name, 'access-control-'),
    );

    expect($headers)->toBe([]);
})->with(['GET', 'OPTIONS'])->with(['/api/v1/no-existe', '/sanctum/csrf-cookie']);
