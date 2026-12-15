<?php

use App\Services\Sms\LogSmsSender;
use Illuminate\Support\Facades\Log;

it('writes the message to the sms log channel outside production', function () {
    Log::shouldReceive('channel')->once()->with('sms')->andReturnSelf();
    Log::shouldReceive('info')->once()->with('SMS to +258841234567: olá');

    (new LogSmsSender('local'))->send('+258841234567', 'olá');
});

it('refuses to run in production', function () {
    (new LogSmsSender('production'))->send('+258841234567', 'código 123456');
})->throws(LogicException::class);
