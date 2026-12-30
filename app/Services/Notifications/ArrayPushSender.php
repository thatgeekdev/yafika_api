<?php

namespace App\Services\Notifications;

use App\Contracts\PushSender;
use App\Enums\PushResult;

/**
 * Driver de testes: guarda os envios em memória e deixa simular tokens inválidos ou falhas.
 */
class ArrayPushSender implements PushSender
{
    /** @var list<array{token: string, title: string, body: string, data: array<string, string>}> */
    private array $sent = [];

    /** @var array<string, PushResult> */
    private array $outcomes = [];

    public function send(string $token, string $title, string $body, array $data): PushResult
    {
        $result = $this->outcomes[$token] ?? PushResult::Sent;

        if ($result === PushResult::Sent) {
            $this->sent[] = ['token' => $token, 'title' => $title, 'body' => $body, 'data' => $data];
        }

        return $result;
    }

    public function willReturn(string $token, PushResult $result): void
    {
        $this->outcomes[$token] = $result;
    }

    /**
     * @return list<array{token: string, title: string, body: string, data: array<string, string>}>
     */
    public function sent(): array
    {
        return $this->sent;
    }
}
