<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\call;

/**
 * Navegador simulado: conserva las cookies y envía el token CSRF como lo hace el frontend.
 *
 * Cada instancia usa otra dirección IP, para que el límite de intentos no se comparta entre pruebas.
 */
final class Browser
{
    /** @var array<string, string> */
    private array $cookies = [];

    private readonly string $ip;

    public function __construct(?string $ip = null)
    {
        $this->ip = $ip ?? long2ip(random_int(0x0A000001, 0x0AFFFFFE));
    }

    /** Copia con las mismas cookies, como si alguien las hubiera obtenido. */
    public function withStolenCookies(): self
    {
        return clone $this;
    }

    /** @return TestResponse<Response> */
    public function login(string $email, string $password): TestResponse
    {
        $this->get('/sanctum/csrf-cookie');

        return $this->post('/auth/login', ['email' => $email, 'password' => $password]);
    }

    /**
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    public function get(string $uri, array $headers = []): TestResponse
    {
        return $this->send('GET', $uri, [], $headers);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    public function post(string $uri, array $data = [], array $headers = []): TestResponse
    {
        return $this->request('POST', $uri, $data, $headers);
    }

    /**
     * @param  array<string, mixed>  $data  En una lectura se envía en la dirección
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    public function request(string $method, string $uri, array $data = [], array $headers = []): TestResponse
    {
        return $method === 'GET'
            ? $this->send($method, $data === [] ? $uri : $uri.'?'.http_build_query($data), [], $headers)
            : $this->send($method, $uri, $data, ['X-XSRF-TOKEN' => $this->cookies['XSRF-TOKEN'] ?? '', ...$headers]);
    }

    public function cookie(string $name): ?string
    {
        return $this->cookies[$name] ?? null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    private function send(string $method, string $uri, array $data, array $headers): TestResponse
    {
        // La aplicación se reutiliza entre solicitudes: se descarta lo que un proceso real no conservaría.
        Session::flush();
        Auth::forgetGuards();
        app()->forgetScopedInstances();

        $server = ['REMOTE_ADDR' => $this->ip, 'CONTENT_TYPE' => 'application/json'];

        foreach (['Referer' => 'http://localhost:8080/', ...$headers] as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        $response = call($method, $uri, [], $this->cookies, [], $server, $data === [] ? null : (string) json_encode($data));

        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
        }

        return $response;
    }
}
