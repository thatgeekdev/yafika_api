<?php

namespace App\Services\Sms;

use App\Contracts\SmsSender;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * Development driver: the message goes to storage/logs/sms.log so the
 * developer can read the code. It refuses to run in production, where a code
 * in a log file would be a security hole.
 */
class LogSmsSender implements SmsSender
{
    public function __construct(private readonly string $environment) {}

    public function send(string $phone, string $message): void
    {
        if ($this->environment === 'production') {
            throw new LogicException('SMS_DRIVER=log cannot be used in production.');
        }

        Log::channel('sms')->info('SMS to '.$phone.': '.$message);
    }
}
