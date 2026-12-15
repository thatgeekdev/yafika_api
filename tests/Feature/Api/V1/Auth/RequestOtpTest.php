<?php

use App\Models\User;

it('sends a registration code and answers 202', function () {
    $this->postJson('/api/v1/auth/otp', ['phone' => '84 123 4567', 'purpose' => 'register'])
        ->assertStatus(202)
        ->assertJsonPath('data.phone', '+258 84 *** **67')
        ->assertJsonPath('data.expires_in', 300)
        ->assertJsonPath('data.resend_in', 60);

    expect(sms()->lastCodeFor('+258841234567'))->toMatch('/^\d{6}$/');
});

it('rejects invalid phone numbers', function (string $phone) {
    $this->postJson('/api/v1/auth/otp', ['phone' => $phone, 'purpose' => 'register'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['details' => ['fields' => ['phone']]]]);

    expect(sms()->messages())->toBeEmpty();
})->with(['123', '881234567', '+27821234567']);

it('rejects unknown purposes', function () {
    $this->postJson('/api/v1/auth/otp', ['phone' => '841234567', 'purpose' => 'login'])
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => ['fields' => ['purpose']]]]);
});

it('refuses a registration code for a number that already has an account', function () {
    User::factory()->create(['phone' => '+258841234567']);

    $this->postJson('/api/v1/auth/otp', ['phone' => '841234567', 'purpose' => 'register'])
        ->assertStatus(422)
        ->assertJsonPath('error.details.fields.phone.0', 'Já existe uma conta com este número. Inicie sessão ou recupere a palavra-passe.');

    expect(sms()->messages())->toBeEmpty();
});

it('sends a reset code to an existing account', function () {
    User::factory()->create(['phone' => '+258841234567']);

    $this->postJson('/api/v1/auth/otp', ['phone' => '841234567', 'purpose' => 'reset_password'])
        ->assertStatus(202);

    expect(sms()->messagesTo('+258841234567'))->toHaveCount(1);
});

it('answers the same for a reset on an unknown number but sends nothing', function () {
    $known = User::factory()->create(['phone' => '+258841234567']);

    $forKnown = $this->postJson('/api/v1/auth/otp', ['phone' => $known->phone, 'purpose' => 'reset_password']);
    $forUnknown = $this->postJson('/api/v1/auth/otp', ['phone' => '851234567', 'purpose' => 'reset_password']);

    $forUnknown->assertStatus(202);
    expect(array_keys($forUnknown->json('data')))->toBe(array_keys($forKnown->json('data')))
        ->and(sms()->messagesTo('+258851234567'))->toBeEmpty();
});

it('sends no reset code to a suspended account', function () {
    User::factory()->suspended()->create(['phone' => '+258841234567']);

    $this->postJson('/api/v1/auth/otp', ['phone' => '841234567', 'purpose' => 'reset_password'])
        ->assertStatus(202);

    expect(sms()->messages())->toBeEmpty();
});

it('returns the cooldown in the error envelope', function () {
    $this->postJson('/api/v1/auth/otp', ['phone' => '841234567', 'purpose' => 'register'])->assertStatus(202);

    $this->postJson('/api/v1/auth/otp', ['phone' => '841234567', 'purpose' => 'register'])
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'otp_cooldown')
        ->assertJsonPath('error.details.retry_after', 60);
});

it('limits how many codes one IP address can request per minute', function () {
    config(['otp.max_per_minute_per_ip' => 3]);

    foreach (['841111111', '842222222', '843333333'] as $phone) {
        $this->postJson('/api/v1/auth/otp', ['phone' => $phone, 'purpose' => 'register'])->assertStatus(202);
    }

    $this->postJson('/api/v1/auth/otp', ['phone' => '844444444', 'purpose' => 'register'])
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'too_many_requests');
});
