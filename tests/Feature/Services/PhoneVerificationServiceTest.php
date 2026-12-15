<?php

use App\Enums\OtpPurpose;
use App\Exceptions\ApiException;
use App\Models\PhoneVerification;
use App\Services\Auth\PhoneVerificationService;

const PHONE = '+258841234567';

function otpService(): PhoneVerificationService
{
    return app(PhoneVerificationService::class);
}

/**
 * Runs the callback and returns the ApiException it throws.
 */
function apiError(Closure $callback): ApiException
{
    try {
        $callback();
    } catch (ApiException $e) {
        return $e;
    }

    throw new RuntimeException('Expected an ApiException.');
}

it('sends a 6-digit code by SMS and stores only its hash', function () {
    otpService()->send(PHONE, OtpPurpose::Register, '10.0.0.1');

    $code = sms()->lastCodeFor(PHONE);
    $row = PhoneVerification::query()->sole();

    expect($code)->toMatch('/^\d{6}$/')
        ->and($row->code_hash)->not->toContain($code)
        ->and($row->code_hash)->toHaveLength(64)
        ->and($row->ip_address)->toBe('10.0.0.1')
        ->and($row->expires_at->isFuture())->toBeTrue();
});

it('accepts the right code once', function () {
    otpService()->send(PHONE, OtpPurpose::Register);
    $code = sms()->lastCodeFor(PHONE);

    otpService()->verify(PHONE, OtpPurpose::Register, $code);

    expect(PhoneVerification::query()->sole()->consumed_at)->not->toBeNull();

    $e = apiError(fn () => otpService()->verify(PHONE, OtpPurpose::Register, $code));
    expect($e->errorCode)->toBe('otp_invalid');
});

it('rejects a wrong code and says how many attempts are left', function () {
    otpService()->send(PHONE, OtpPurpose::Register);

    $e = apiError(fn () => otpService()->verify(PHONE, OtpPurpose::Register, '000000x'));

    expect($e->errorCode)->toBe('otp_invalid')
        ->and($e->status)->toBe(422)
        ->and($e->details)->toBe(['remaining_attempts' => 4]);
});

it('locks the code after 5 wrong attempts, even if the right code comes next', function () {
    otpService()->send(PHONE, OtpPurpose::Register);
    $code = sms()->lastCodeFor(PHONE);

    foreach (range(1, 4) as $_) {
        expect(apiError(fn () => otpService()->verify(PHONE, OtpPurpose::Register, 'errado'))->errorCode)
            ->toBe('otp_invalid');
    }

    expect(apiError(fn () => otpService()->verify(PHONE, OtpPurpose::Register, 'errado'))->errorCode)
        ->toBe('otp_too_many_attempts');

    $e = apiError(fn () => otpService()->verify(PHONE, OtpPurpose::Register, $code));
    expect($e->errorCode)->toBe('otp_too_many_attempts')
        ->and($e->status)->toBe(429);
});

it('rejects an expired code', function () {
    otpService()->send(PHONE, OtpPurpose::Register);
    $code = sms()->lastCodeFor(PHONE);

    $this->travel(5)->minutes();
    $this->travel(1)->seconds();

    expect(apiError(fn () => otpService()->verify(PHONE, OtpPurpose::Register, $code))->errorCode)
        ->toBe('otp_invalid');
});

it('does not accept a code issued for another purpose', function () {
    otpService()->send(PHONE, OtpPurpose::ResetPassword);
    $code = sms()->lastCodeFor(PHONE);

    expect(apiError(fn () => otpService()->verify(PHONE, OtpPurpose::Register, $code))->errorCode)
        ->toBe('otp_invalid');
});

it('does not accept a code issued for another number', function () {
    otpService()->send(PHONE, OtpPurpose::Register);
    $code = sms()->lastCodeFor(PHONE);

    expect(apiError(fn () => otpService()->verify('+258851234567', OtpPurpose::Register, $code))->errorCode)
        ->toBe('otp_invalid');
});

it('invalidates the previous code when a new one is sent', function () {
    otpService()->send(PHONE, OtpPurpose::Register);
    $first = sms()->lastCodeFor(PHONE);

    $this->travel(61)->seconds();
    otpService()->send(PHONE, OtpPurpose::Register);
    $second = sms()->lastCodeFor(PHONE);

    if ($first !== $second) {
        expect(apiError(fn () => otpService()->verify(PHONE, OtpPurpose::Register, $first))->errorCode)
            ->toBe('otp_invalid');
    }

    otpService()->verify(PHONE, OtpPurpose::Register, $second);

    expect(PhoneVerification::query()->whereNotNull('invalidated_at')->count())->toBe(1);
});

it('refuses a new code during the resend cooldown', function () {
    otpService()->send(PHONE, OtpPurpose::Register);
    $this->travel(20)->seconds();

    $e = apiError(fn () => otpService()->send(PHONE, OtpPurpose::Register));

    expect($e->errorCode)->toBe('otp_cooldown')
        ->and($e->status)->toBe(429)
        ->and($e->details['retry_after'])->toBe(40)
        ->and(sms()->messagesTo(PHONE))->toHaveCount(1);
});

it('refuses more than 5 codes per hour for the same number', function () {
    foreach (range(1, 5) as $_) {
        otpService()->send(PHONE, OtpPurpose::Register);
        $this->travel(61)->seconds();
    }

    $e = apiError(fn () => otpService()->send(PHONE, OtpPurpose::Register));

    expect($e->errorCode)->toBe('otp_limit_reached')
        ->and($e->details['retry_after'])->toBeGreaterThan(0)
        ->and(sms()->messagesTo(PHONE))->toHaveCount(5);

    $this->travel(1)->hours();
    otpService()->send(PHONE, OtpPurpose::Register);

    expect(sms()->messagesTo(PHONE))->toHaveCount(6);
});
