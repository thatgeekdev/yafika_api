<?php

use App\Enums\OtpPurpose;
use App\Models\User;
use App\Services\Auth\PhoneVerificationService;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sends a registration code to the number and returns it, as the app would
 * after the user types it from the SMS.
 */
function registrationCode(string $phone = '+258841234567'): string
{
    app(PhoneVerificationService::class)->send($phone, OtpPurpose::Register);

    return (string) sms()->lastCodeFor($phone);
}

/**
 * @return array<string, string>
 */
function registrationPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Maria Joaquina',
        'phone' => '84 123 4567',
        'password' => 'segredo123',
        'device_name' => 'Samsung A14',
    ], $overrides);
}

it('creates the account, verifies the phone and returns a token', function () {
    $code = registrationCode();

    $response = $this->postJson('/api/v1/auth/register', registrationPayload(['otp_code' => $code]));

    $response->assertCreated()
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.user.name', 'Maria Joaquina')
        ->assertJsonPath('data.user.phone', '+258841234567')
        ->assertJsonPath('data.user.status', 'active')
        ->assertJsonMissingPath('data.user.password')
        ->assertJsonStructure(['data' => ['token', 'token_type', 'expires_at', 'user' => ['id', 'phone_verified_at']]]);

    $user = User::query()->where('phone', '+258841234567')->sole();
    expect($user->phone_verified_at)->not->toBeNull()
        ->and(password_verify('segredo123', $user->password))->toBeTrue();
});

it('names the token after the device and makes it expire in 30 days', function () {
    $this->postJson('/api/v1/auth/register', registrationPayload(['otp_code' => registrationCode()]))
        ->assertCreated();

    $token = PersonalAccessToken::query()->sole();

    expect($token->name)->toBe('Samsung A14')
        ->and($token->expires_at?->isSameDay(now()->addDays(30)))->toBeTrue();
});

it('returns a token that authenticates later requests', function () {
    $token = $this->postJson('/api/v1/auth/register', registrationPayload(['otp_code' => registrationCode()]))
        ->json('data.token');

    expect(PersonalAccessToken::findToken($token)?->tokenable?->getKey())
        ->toBe(User::query()->sole()->getKey());
});

it('refuses a wrong code and creates nothing', function () {
    registrationCode();

    $this->postJson('/api/v1/auth/register', registrationPayload(['otp_code' => '0000000']))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'otp_invalid');

    expect(User::query()->count())->toBe(0);
});

it('refuses registration without having requested a code', function () {
    $this->postJson('/api/v1/auth/register', registrationPayload(['otp_code' => '123456']))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'otp_invalid');
});

it('refuses a number that already has an account', function () {
    $code = registrationCode();
    User::factory()->create(['phone' => '+258841234567']);

    $this->postJson('/api/v1/auth/register', registrationPayload(['otp_code' => $code]))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['details' => ['fields' => ['phone']]]]);
});

it('validates every field', function (array $overrides, string $field) {
    $this->postJson('/api/v1/auth/register', registrationPayload(array_merge(['otp_code' => '123456'], $overrides)))
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => ['fields' => [$field]]]]);
})->with([
    'name missing' => [['name' => ''], 'name'],
    'name too short' => [['name' => 'A'], 'name'],
    'invalid phone' => [['phone' => '123'], 'phone'],
    'short password' => [['password' => 'abc12'], 'password'],
    'password without digits' => [['password' => 'sotexto'], 'password'],
    'password without letters' => [['password' => '12345678'], 'password'],
    'code with letters' => [['otp_code' => '12ab56'], 'otp_code'],
    'device missing' => [['device_name' => ''], 'device_name'],
]);

it('does not let the same code create two accounts', function () {
    $code = registrationCode();

    $this->postJson('/api/v1/auth/register', registrationPayload(['otp_code' => $code]))->assertCreated();
    User::query()->delete();

    $this->postJson('/api/v1/auth/register', registrationPayload(['otp_code' => $code]))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'otp_invalid');
});

it('gives every new account the customer role', function () {
    $code = registrationCode();

    $this->postJson('/api/v1/auth/register', registrationPayload(['otp_code' => $code]))
        ->assertCreated()
        ->assertJsonPath('data.user.roles', ['cliente']);

    $user = User::query()->where('phone', '+258841234567')->sole();
    expect($user->getRoleNames()->all())->toBe(['cliente'])
        ->and($user->getAllPermissions())->toBeEmpty();
});

it('ignores a role or permission sent by the client at registration', function () {
    $code = registrationCode();

    $this->postJson('/api/v1/auth/register', registrationPayload([
        'otp_code' => $code,
        'role' => 'admin',
        'roles' => ['admin'],
        'is_admin' => true,
        'permissions' => ['users.manage_roles'],
    ]))->assertCreated();

    $user = User::query()->where('phone', '+258841234567')->sole();
    expect($user->getRoleNames()->all())->toBe(['cliente'])
        ->and($user->hasRole('admin'))->toBeFalse()
        ->and($user->getAllPermissions())->toBeEmpty();
});
