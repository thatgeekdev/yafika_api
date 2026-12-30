<?php

namespace App\Jobs;

use App\Contracts\PushSender;
use App\Enums\PushResult;
use App\Models\DeviceToken;
use App\Models\UserNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Envia o push de uma notificação a todos os dispositivos do utilizador.
 * Tokens que o fornecedor recusa como inexistentes são apagados; falhas passageiras repetem-se.
 */
class SendPushNotification implements ShouldQueue
{
    use Queueable;

    public int $backoff = 30;

    public int $tries = 3;

    public function __construct(public readonly string $notificationId) {}

    public function handle(PushSender $sender): void
    {
        $notification = UserNotification::query()->find($this->notificationId);

        if ($notification === null) {
            return;
        }

        $data = ['notification_id' => $notification->id, 'type' => $notification->type]
            + array_map('strval', $notification->data ?? []);

        $failed = false;

        foreach (DeviceToken::query()->where('user_id', $notification->user_id)->get() as $device) {
            $result = $sender->send($device->token, $notification->title, $notification->body, $data);

            if ($result === PushResult::InvalidToken) {
                $device->delete();
            } elseif ($result === PushResult::Failed) {
                $failed = true;
            }
        }

        if ($failed) {
            $this->release($this->backoff);
        }
    }
}
