<?php

use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create([
        'phone' => '+258841234567',
        'password' => 'antiga123',
    ]);
});

function requestResetCode(string $phone = '841234567'): ?string
{
    test()->postJson('/api/v1/auth/otp', ['phone' => $phone, 'purpose' => 'reset_password'])->assertStatus(202);

    return sms()->lastCodeFor('+258'.substr(preg_replace('/\D/', '', $phone) ?? '', -9));
}

function resetPassword(array $data): Illuminate\Testing\TestResponse
{
    return test()->postJson('/api/v1/auth/password/reset', array_merge([
        'phone' => '841234567',
        'password' => 'nova12345',
    ], $data));
}

it('sets a new password with the SMS code', function () {
    $code = requestResetCode();

    resetPassword(['otp_code' => $code])
        ->assertOk()
        ->assertJsonPath('data.message', 'Palavra-passe alterada. Inicie sessão com a nova palavra-passe.');

    $this->postJson('/api/v1/auth/login', ['phone' => '841234567', 'password' => 'nova12345', 'device_name' => 'X'])
        ->assertOk();
    $this->postJson('/api/v1/auth/login', ['phone' => '841234567', 'password' => 'antiga123', 'device_name' => 'X'])
        ->assertStatus(401);
});

it('signs out every device after the change', function () {
    $oldToken = $this->user->createToken('Telemóvel perdido')->plainTextToken;

    resetPassword(['otp_code' => requestResetCode()])->assertOk();

    expect($this->user->tokens()->count())->toBe(0);
    $this->withHeader('Authorization', 'Bearer '.$oldToken)->getJson('/api/v1/me')->assertStatus(401);
});

it('refuses a wrong code and keeps the old password', function () {
    requestResetCode();

    resetPassword(['otp_code' => '0000000'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'otp_invalid');

    expect(password_verify('antiga123', (string) $this->user->fresh()?->password))->toBeTrue();
});

it('refuses a registration code', function () {
    $this->postJson('/api/v1/auth/otp', ['phone' => '851234567', 'purpose' => 'register'])->assertStatus(202);
    User::factory()->create(['phone' => '+258851234567']);

    resetPassword(['phone' => '851234567', 'otp_code' => sms()->lastCodeFor('+258851234567')])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'otp_invalid');
});

it('gives the same answer for an unknown number', function () {
    expect(requestResetCode('851234567'))->toBeNull();

    resetPassword(['phone' => '851234567', 'otp_code' => '123456'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'otp_invalid');
});

it('does not reset the password of an account suspended after the code was sent', function () {
    $code = requestResetCode();
    $this->user->suspend();

    resetPassword(['otp_code' => $code])->assertStatus(422)->assertJsonPath('error.code', 'otp_invalid');
});

it('applies the password rules', function () {
    resetPassword(['otp_code' => '123456', 'password' => 'curta'])
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => ['fields' => ['password']]]]);
});
