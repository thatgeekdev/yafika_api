<?php

use App\Enums\OtpPurpose;
use App\Services\Auth\PhoneVerificationService;
use App\Services\Sms\FixedCodeSmsSender;

const FIXED_PHONE = '+258841234567';

beforeEach(function () {
    config(['otp.sms_driver' => 'fixed', 'otp.fixed_code' => '123456', 'otp.length' => 6]);
    app()->forgetInstance(App\Contracts\SmsSender::class);
    app()->forgetInstance(PhoneVerificationService::class);
});

it('em staging o código é sempre o fixo e verifica-se', function () {
    app()->detectEnvironment(fn () => 'staging');
    $service = app(PhoneVerificationService::class);

    $service->send(FIXED_PHONE, OtpPurpose::Register);

    expect(fn () => $service->verify(FIXED_PHONE, OtpPurpose::Register, '123456'))->not->toThrow(Throwable::class);
});

it('um código diferente do fixo é recusado', function () {
    app()->detectEnvironment(fn () => 'staging');
    $service = app(PhoneVerificationService::class);
    $service->send(FIXED_PHONE, OtpPurpose::Register);

    expect(fn () => $service->verify(FIXED_PHONE, OtpPurpose::Register, '654321'))->toThrow(App\Exceptions\ApiException::class);
});

it('recusa correr em produção', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => app(PhoneVerificationService::class))->toThrow(LogicException::class);
    expect(fn () => FixedCodeSmsSender::guard('production'))->toThrow(LogicException::class);
});
