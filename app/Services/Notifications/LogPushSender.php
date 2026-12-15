<?php

namespace App\Services\Notifications;

use App\Contracts\PushSender;
use App\Enums\PushResult;
use Illuminate\Support\Facades\Log;

/**
 * Desenvolvimento: regista que houve um push, nunca o texto nem o token.
 */
class LogPushSender implements PushSender
{
    public function send(string $token, string $title, string $body, array $data): PushResult
    {
        Log::info('push.simulated', ['type' => $data['type'] ?? null]);

        return PushResult::Sent;
    }
}
