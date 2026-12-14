<?php

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function () {
    $this->user = User::factory()->create([
        'phone' => '+258841234567',
        'password' => 'segredo123',
    ]);
});

function login(array $overrides = []): Illuminate\Testing\TestResponse
{
    return test()->postJson('/api/v1/auth/login', array_merge([
        'phone' => '84 123 4567',
        'password' => 'segredo123',
        'device_name' => 'Tecno Spark',
    ], $overrides));
}

it('signs in with phone and password', function () {
    login()
        ->assertOk()
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.user.id', $this->user->id)
        ->assertJsonStructure(['data' => ['token', 'expires_at', 'user']]);

    expect($this->user->fresh()?->last_login_at)->not->toBeNull()
        ->and(PersonalAccessToken::query()->sole()->name)->toBe('Tecno Spark');
});

it('accepts the number written in international format', function () {
    login(['phone' => '+258 84 123 4567'])->assertOk();
});

it('gives one token per device', function () {
    login(['device_name' => 'Telemóvel'])->assertOk();
    login(['device_name' => 'Tablet'])->assertOk();

    expect($this->user->tokens()->pluck('name')->all())->toEqualCanonicalizing(['Telemóvel', 'Tablet']);
});

it('answers the same for a wrong password and an unknown number', function () {
    $wrongPassword = login(['password' => 'errada123']);
    $unknownNumber = login(['phone' => '851234567']);

    $wrongPassword->assertStatus(401)->assertJsonPath('error.code', 'invalid_credentials');
    $unknownNumber->assertStatus(401)->assertJsonPath('error.code', 'invalid_credentials');
    expect($wrongPassword->json('error.message'))->toBe($unknownNumber->json('error.message'));
});

it('refuses the 6th failed attempt with 429', function () {
    foreach (range(1, 5) as $_) {
        login(['password' => 'errada123'])->assertStatus(401);
    }

    login(['password' => 'errada123'])
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'too_many_login_attempts');

    // Even the right password waits until the lock expires.
    login()->assertStatus(429);

    $this->travel(61)->seconds();
    login()->assertOk();
});

it('resets the failure counter after a successful login', function () {
    foreach (range(1, 4) as $_) {
        login(['password' => 'errada123'])->assertStatus(401);
    }
    login()->assertOk();

    foreach (range(1, 5) as $_) {
        login(['password' => 'errada123'])->assertStatus(401);
    }
});

it('tells a suspended user only after the right password', function () {
    $this->user->suspend();

    login(['password' => 'errada123'])->assertStatus(401);
    login()->assertStatus(403)->assertJsonPath('error.code', 'account_suspended');

    expect($this->user->tokens()->count())->toBe(0);
});

it('lets a pending account sign in to follow its approval', function () {
    $this->user->forceFill(['status' => 'pending'])->save();

    login()->assertOk()->assertJsonPath('data.user.status', 'pending');
});

it('validates the input', function () {
    test()->postJson('/api/v1/auth/login', [])
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => ['fields' => ['phone', 'password', 'device_name']]]]);
});
