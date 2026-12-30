<?php

use App\Support\PhoneNumber;

it('normalises the usual ways of writing a Mozambican mobile number', function (string $input) {
    expect(PhoneNumber::normalize($input))->toBe('+258841234567');
})->with([
    'local' => '841234567',
    'local with spaces' => '84 123 4567',
    'local with dashes' => '84-123-4567',
    'international' => '+258841234567',
    'international with spaces' => '+258 84 123 4567',
    'without plus' => '258841234567',
    'with 00 prefix' => '00258841234567',
]);

it('accepts every mobile network prefix', function (string $prefix) {
    expect(PhoneNumber::normalize($prefix.'1234567'))->toBe('+258'.$prefix.'1234567');
})->with(PhoneNumber::MOBILE_PREFIXES);

it('rejects numbers that are not Mozambican mobiles', function (?string $input) {
    expect(PhoneNumber::normalize($input))->toBeNull()
        ->and(PhoneNumber::isValid($input))->toBeFalse();
})->with([
    'null' => null,
    'empty' => '',
    'landline Beira' => '23 312 345',
    'unknown prefix' => '881234567',
    'too short' => '84123456',
    'too long' => '8412345678',
    'other country' => '+27821234567',
    'letters' => 'abc',
]);

it('masks the middle digits', function () {
    expect(PhoneNumber::mask('+258841234567'))->toBe('+258 84 *** **67');
});
