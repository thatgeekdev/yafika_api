<?php

use App\Exceptions\ApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Throwaway routes registered only for these tests, inside the real "api"
| middleware group, so the whole pipeline (middleware + exception rendering)
| is exercised exactly as in production.
*/
beforeEach(function () {
    Route::middleware('api')->prefix('api/v1/_test')->group(function () {
        Route::post('validation', fn (Request $request) => $request->validate([
            'phone' => ['required', 'string'],
        ]));
        Route::get('auth', fn () => 'never')->middleware('auth:sanctum');
        Route::get('forbidden', fn () => abort(403));
        Route::get('conflict', fn () => throw new ApiException(
            'invalid_transition', 'O pedido já foi aceite pela loja.', 409, ['status' => 'accepted'],
        ));
        Route::get('crash', fn () => throw new RuntimeException('segredo interno: senha=123'));
        Route::get('throttled', fn () => 'ok')->middleware('throttle:1,1');
    });
});

function expectErrorEnvelope($response, int $status, string $code): void
{
    $response->assertStatus($status)
        ->assertJsonPath('error.code', $code)
        ->assertJsonStructure(['error' => ['code', 'message', 'details', 'request_id']]);

    expect($response->json('error.request_id'))->toBe($response->headers->get('X-Request-Id'));
}

it('returns 404 in the error envelope for unknown API routes', function () {
    expectErrorEnvelope($this->getJson('/api/v1/nao-existe'), 404, 'not_found');
});

it('returns 404 even when the client does not ask for JSON', function () {
    $response = $this->get('/api/v1/nao-existe', ['Accept' => 'text/html']);

    expectErrorEnvelope($response, 404, 'not_found');
    expect($response->headers->get('Content-Type'))->toContain('application/json');
});

it('returns 405 for an unsupported method', function () {
    expectErrorEnvelope($this->postJson('/api/v1/health'), 405, 'method_not_allowed');
});

it('returns 422 with the invalid fields', function () {
    $response = $this->postJson('/api/v1/_test/validation', []);

    expectErrorEnvelope($response, 422, 'validation_failed');
    expect($response->json('error.details.fields'))->toHaveKey('phone');
});

it('returns 401 for a protected route without a token', function () {
    expectErrorEnvelope($this->getJson('/api/v1/_test/auth'), 401, 'unauthenticated');
});

it('returns 401 instead of redirecting when the client does not ask for JSON', function () {
    expectErrorEnvelope($this->get('/api/v1/_test/auth'), 401, 'unauthenticated');
});

it('returns 403 when the action is not allowed', function () {
    expectErrorEnvelope($this->getJson('/api/v1/_test/forbidden'), 403, 'forbidden');
});

it('returns business-rule errors with their own code, status and details', function () {
    $response = $this->getJson('/api/v1/_test/conflict');

    expectErrorEnvelope($response, 409, 'invalid_transition');
    $response->assertJsonPath('error.message', 'O pedido já foi aceite pela loja.')
        ->assertJsonPath('error.details.status', 'accepted');
});

it('hides the details of unexpected errors when debug is off', function () {
    config(['app.debug' => false]);

    $response = $this->getJson('/api/v1/_test/crash');

    expectErrorEnvelope($response, 500, 'server_error');
    expect($response->getContent())
        ->not->toContain('segredo')
        ->not->toContain('RuntimeException')
        ->not->toContain('.php');
});

it('returns 429 with Retry-After when the rate limit is exceeded', function () {
    $this->getJson('/api/v1/_test/throttled')->assertOk();

    $response = $this->getJson('/api/v1/_test/throttled');

    expectErrorEnvelope($response, 429, 'too_many_requests');
    expect($response->headers->has('Retry-After'))->toBeTrue();
});
