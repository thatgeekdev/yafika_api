<?php

use App\Support\DecimalInput;

it('converts what the team types into integers without floats', function (string $input, int $scale, int $expected) {
    expect(DecimalInput::toScaled($input, $scale))->toBe($expected);
})->with([
    ['100', 2, 10000],
    ['100,50', 2, 10050],
    ['100.5', 2, 10050],
    ['0,05', 2, 5],
    ['1 234,56', 2, 123456],
    ['1,30', 4, 13000],
    ['80', 2, 8000],
    ['80,25', 2, 8025],
    ['0', 2, 0],
]);

it('refuses what is not a positive number', function (string $input) {
    DecimalInput::toScaled($input, 2);
})->with(['', 'abc', '-5', '1,2,3', '12,345', '1e5', ',5'])->throws(InvalidArgumentException::class);

it('formats integers back for the form fields', function () {
    expect(DecimalInput::fromScaled(10050, 2))->toBe('100,50')
        ->and(DecimalInput::fromScaled(5, 2))->toBe('0,05')
        ->and(DecimalInput::fromScaled(13000, 4))->toBe('1,3000')
        ->and(DecimalInput::fromScaled(8000, 2))->toBe('80,00')
        ->and(DecimalInput::fromScaled(null, 2))->toBe('');
});
