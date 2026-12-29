<?php

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;

/*
| T-106: the API reference at /docs/api lists every endpoint, and its page
| works under the Content Security Policy.
*/

it('documents every API endpoint', function () {
    $spec = $this->getJson('/docs/api.json')->assertOk()->json();

    $documented = collect($spec['paths'])->flatMap(fn (array $operations, string $path) => collect(array_keys($operations))
        ->filter(fn (string $method) => in_array($method, ['get', 'post', 'put', 'patch', 'delete'], true))
        ->map(fn (string $method) => strtoupper($method).' /api'.preg_replace('/\{[^}]+\}/', '{}', $path)))
        ->sort()->values()->all();

    $routes = collect(Router::getRoutes()->getRoutes())
        ->filter(fn (Route $route) => str_starts_with($route->uri(), 'api/v1/'))
        ->flatMap(fn (Route $route) => collect($route->methods())
            ->reject(fn (string $method) => $method === 'HEAD')
            ->map(fn (string $method) => $method.' /'.preg_replace('/\{[^}]+\}/', '{}', $route->uri())))
        ->sort()->values()->all();

    expect($routes)->not->toBeEmpty()
        ->and($documented)->toBe($routes)
        ->and($spec['info']['title'])->toBe('Taskora API')
        ->and($spec['components']['securitySchemes'])->toHaveKey('http');

    // Endpoints inside a company ask for the X-Company header.
    expect(collect($spec['paths']['/v1/projects']['get']['parameters'])->pluck('name'))->toContain('X-Company')
        ->and($spec['paths']['/v1/ping']['get']['security'])->toBe([]);
});

it('shows the reference to visitors under the page’s security policy', function () {
    $response = $this->get('/docs/api')->assertOk()->assertSee('elements-api', false);
    $policy = (string) $response->headers->get('Content-Security-Policy');

    expect($policy)->toContain("script-src 'self' 'nonce-")
        ->and($policy)->toContain(SecurityHeaders::API_DOCS_VIEWER)
        ->and($response->getContent())->toContain('integrity="sha384-');

    // Other pages don't allow the viewer.
    expect((string) $this->get('/')->headers->get('Content-Security-Policy'))->not->toContain('unpkg.com');
});

it('can be closed', function () {
    config(['taskora.security.api_docs' => false]);

    $this->get('/docs/api')->assertForbidden();
    $this->getJson('/docs/api.json')->assertForbidden();
});
