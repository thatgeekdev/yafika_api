<?php

use App\Models\User;

/**
 * Sends the request with a real Bearer token, as the app does, and forgets the
 * resolved user afterwards so the next request authenticates from scratch.
 */
function withToken(string $token, string $method, string $uri): Illuminate\Testing\TestResponse
{
    $response = test()->withHeader('Authorization', 'Bearer '.$token)->json($method, $uri);
    app('auth')->forgetGuards();

    return $response;
}

it('signs out only the current device', function () {
    $user = User::factory()->create();
    $phone = $user->createToken('Telemóvel')->plainTextToken;
    $tablet = $user->createToken('Tablet')->plainTextToken;

    withToken($phone, 'POST', '/api/v1/auth/logout')->assertNoContent();

    withToken($phone, 'GET', '/api/v1/me')->assertStatus(401);
    withToken($tablet, 'GET', '/api/v1/me')->assertOk();
});

it('signs out every device of the account', function () {
    $user = User::factory()->create();
    $phone = $user->createToken('Telemóvel')->plainTextToken;
    $tablet = $user->createToken('Tablet')->plainTextToken;

    withToken($phone, 'POST', '/api/v1/auth/logout-all')->assertNoContent();

    withToken($phone, 'GET', '/api/v1/me')->assertStatus(401);
    withToken($tablet, 'GET', '/api/v1/me')->assertStatus(401);
});

it('does not touch the sessions of other users', function () {
    $ana = User::factory()->create();
    $bruno = User::factory()->create();
    $anaToken = $ana->createToken('Telemóvel')->plainTextToken;
    $brunoToken = $bruno->createToken('Telemóvel')->plainTextToken;

    withToken($anaToken, 'POST', '/api/v1/auth/logout-all')->assertNoContent();

    withToken($brunoToken, 'GET', '/api/v1/me')->assertOk()->assertJsonPath('data.id', $bruno->id);
});

it('rejects an expired token', function () {
    $user = User::factory()->create();
    $token = $user->createToken('Telemóvel', ['*'], now()->addDay())->plainTextToken;

    $this->travel(2)->days();

    withToken($token, 'GET', '/api/v1/me')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
});

it('requires a token to sign out', function () {
    $this->postJson('/api/v1/auth/logout')->assertStatus(401);
});
