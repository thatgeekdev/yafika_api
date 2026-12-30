<?php

namespace App\Services\Sms;

use App\Contracts\SmsSender;

/**
 * Test driver: keeps every message in memory so tests can read the code that
 * was "sent" without any network call.
 */
class ArraySmsSender implements SmsSender
{
    /** @var list<array{phone: string, message: string}> */
    private array $messages = [];

    public function send(string $phone, string $message): void
    {
        $this->messages[] = ['phone' => $phone, 'message' => $message];
    }

    /**
     * @return list<array{phone: string, message: string}>
     */
    public function messages(): array
    {
        return $this->messages;
    }

    /**
     * @return list<array{phone: string, message: string}>
     */
    public function messagesTo(string $phone): array
    {
        return array_values(array_filter($this->messages, fn (array $m) => $m['phone'] === $phone));
    }

    /**
     * The digits of the most recent code sent to the number, if any.
     */
    public function lastCodeFor(string $phone): ?string
    {
        $messages = $this->messagesTo($phone);
        $last = end($messages);

        if ($last === false || preg_match('/\b(\d{4,8})\b/', $last['message'], $m) !== 1) {
            return null;
        }

        return $m[1];
    }
}
