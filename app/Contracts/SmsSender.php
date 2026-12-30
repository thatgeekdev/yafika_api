<?php

namespace App\Contracts;

/**
 * Sends a text message to a phone number in E.164 format.
 *
 * Implementations must never write the message body to the application logs
 * in production: it may contain a one-time code.
 */
interface SmsSender
{
    public function send(string $phone, string $message): void;
}
