<?php

namespace App\Services\Notifications;

use App\Enums\NotificationType;
use App\Jobs\SendPushNotification;
use App\Models\StoreMember;
use App\Models\UserNotification;

/**
 * Cria a notificação (central) e põe o push em fila. Chamado dentro da transacção do evento:
 * se o evento for desfeito, a notificação também; o push só sai depois do commit.
 */
class NotificationService
{
    /**
     * Dados que nunca podem seguir num push: o código de entrega é só do ecrã do cliente.
     */
    private const FORBIDDEN_DATA = ['code', 'delivery_code', 'otp', 'password', 'token'];

    /**
     * @param  array<string, scalar>  $params  Valores para o texto (":number")
     * @param  array<string, scalar>  $data  Identificadores para a app abrir o ecrã certo
     */
    public function notifyUser(int $userId, NotificationType $type, array $params = [], array $data = []): UserNotification
    {
        $data = array_diff_key($data, array_flip(self::FORBIDDEN_DATA));

        $notification = UserNotification::query()->create([
            'user_id' => $userId,
            'type' => $type->value,
            'title' => (string) trans("notifications.{$type->value}.title", $params, 'pt'),
            'body' => (string) trans("notifications.{$type->value}.body", $params, 'pt'),
            'data' => $data === [] ? null : $data,
            'created_at' => now(),
        ]);

        SendPushNotification::dispatch($notification->id)->afterCommit();

        return $notification;
    }

    /**
     * Alerta para toda a equipa de uma loja.
     *
     * @param  array<string, scalar>  $params
     * @param  array<string, scalar>  $data
     */
    public function notifyStore(int $storeId, NotificationType $type, array $params = [], array $data = []): void
    {
        $userIds = StoreMember::query()->where('store_id', $storeId)->pluck('user_id')->unique();

        foreach ($userIds as $userId) {
            $this->notifyUser((int) $userId, $type, $params, $data);
        }
    }
}
