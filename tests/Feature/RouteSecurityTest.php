<?php

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;

/**
 * Falha se alguém acrescentar uma rota da API sem autenticação (ou sem a pôr aqui, de propósito).
 */
const PUBLIC_ROUTES = [
    'GET api/v1/health',
    'POST api/v1/auth/otp',
    'POST api/v1/auth/register',
    'POST api/v1/auth/login',
    'POST api/v1/auth/password/reset',
    'GET api/v1/stores',
    'GET api/v1/stores/{store}',
    'GET api/v1/stores/{store}/menu',
    'POST api/v1/webhooks/payments/{provider}',
];

/**
 * Os nomes dos middlewares aparecem já resolvidos (Authenticate:sanctum, Authorize:permissão).
 */
function hasMiddleware(LaravelRoute $route, string $resolved, string $alias): bool
{
    return collect($route->gatherMiddleware())->contains(
        fn ($m) => is_string($m) && (str_contains($m, $resolved) || str_starts_with($m, $alias)),
    );
}

function apiRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (LaravelRoute $r) => str_starts_with($r->uri(), 'api/v1'))
        ->all();
}

it('has no API route without authentication, except the listed public ones', function () {
    $open = [];

    foreach (apiRoutes() as $route) {
        $methods = array_diff($route->methods(), ['HEAD']);
        $guarded = hasMiddleware($route, 'Authenticate:', 'auth:');

        if (! $guarded) {
            foreach ($methods as $method) {
                $open[] = $method.' '.$route->uri();
            }
        }
    }

    sort($open);
    $allowed = PUBLIC_ROUTES;
    sort($allowed);

    $unexpected = array_values(array_diff($open, $allowed));

    expect($unexpected)->toBe([], 'Rotas sem autenticação que não estão na lista pública: '.implode(', ', $unexpected));
});

it('protects every admin route with a permission', function () {
    $missing = [];

    foreach (apiRoutes() as $route) {
        if (! str_starts_with($route->uri(), 'api/v1/admin/')) {
            continue;
        }

        $hasCan = hasMiddleware($route, 'Authorize:', 'can:');

        if (! $hasCan) {
            $missing[] = implode('|', $route->methods()).' '.$route->uri();
        }
    }

    expect($missing)->toBe([], 'Rotas de administração sem permissão: '.implode(', ', $missing));
});

it('rejects every non-public API route for an anonymous caller', function () {
    foreach (apiRoutes() as $route) {
        $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
        $uri = '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());
        $key = $method.' '.$route->uri();

        if (in_array($key, PUBLIC_ROUTES, true)) {
            continue;
        }

        $this->json($method, $uri)->assertUnauthorized();
    }
});

it('sends security headers and never caches an authenticated response', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'no-referrer');

    $user = App\Models\User::factory()->create();
    $token = $user->createToken('app')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
});

it('does not allow any browser origin by default', function () {
    $response = $this->withHeaders(['Origin' => 'https://evil.example', 'Access-Control-Request-Method' => 'GET'])->options('/api/v1/stores');

    expect($response->headers->get('Access-Control-Allow-Origin'))->toBeNull();
});
