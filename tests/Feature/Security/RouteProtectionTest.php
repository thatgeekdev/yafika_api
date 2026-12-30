<?php

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;

/*
| Every API v1 route requires a token from an active account, except the ones
| listed here on purpose. Adding a public route means adding it to this list,
| which makes the decision visible in code review.
*/
const PUBLIC_API_ROUTES = [
    'api.v1.health',
    'api.v1.auth.otp',
    'api.v1.auth.register',
    'api.v1.auth.login',
    'api.v1.auth.password.reset',
    'api.v1.stores.index',
    'api.v1.stores.show',
    'api.v1.stores.menu',
    'api.v1.webhooks.payments',
];

/**
 * @return list<Route>
 */
function apiV1Routes(): array
{
    return array_values(array_filter(
        RouteFacade::getRoutes()->getRoutes(),
        fn (Route $route) => str_starts_with($route->uri(), 'api/v1/'),
    ));
}

it('gives every API v1 route a name', function () {
    foreach (apiV1Routes() as $route) {
        expect($route->getName())->not->toBeNull("Route {$route->uri()} has no name.");
    }
});

it('protects every non-public API v1 route with a token and the active-account check', function () {
    $protected = 0;

    foreach (apiV1Routes() as $route) {
        if (in_array($route->getName(), PUBLIC_API_ROUTES, true)) {
            continue;
        }

        $middleware = $route->gatherMiddleware();

        expect(in_array('auth:sanctum', $middleware, true))
            ->toBeTrue("Route {$route->getName()} is not authenticated.")
            ->and(in_array('active', $middleware, true))
            ->toBeTrue("Route {$route->getName()} does not refuse suspended accounts.");

        $protected++;
    }

    expect($protected)->toBeGreaterThan(0);
});

it('rate limits every public route that is not the health check', function () {
    foreach (apiV1Routes() as $route) {
        if (! in_array($route->getName(), PUBLIC_API_ROUTES, true) || $route->getName() === 'api.v1.health') {
            continue;
        }

        $throttles = array_filter($route->gatherMiddleware(), fn ($m) => is_string($m) && str_starts_with($m, 'throttle:'));

        expect($throttles)->not->toBeEmpty("Public route {$route->getName()} has no rate limit.");
    }
});

it('keeps the public list in sync with the real routes', function () {
    $names = array_map(fn (Route $route) => $route->getName(), apiV1Routes());

    foreach (PUBLIC_API_ROUTES as $public) {
        expect($names)->toContain($public);
    }
});
