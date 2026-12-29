<?php

use App\Enums\OtpPurpose;
use App\Services\Auth\PhoneVerificationService;

it('a mensagem do código cabe num só SMS mesmo com acentos', function () {
    app(PhoneVerificationService::class)->send('+258840000001', OtpPurpose::Register);

    $message = sms()->messages()[0]['message'];

    expect(mb_strlen($message))->toBeLessThanOrEqual(70)
        ->and($message)->toStartWith('Yafika: código ')
        ->and($message)->toContain('min.');
});
