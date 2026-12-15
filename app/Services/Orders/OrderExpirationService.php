<?php

namespace App\Services\Orders;

use App\Enums\OrderActor;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\SettingKey;
use App\Events\OrderAutoCancelled;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Services\Admin\PlatformSettings;
use Carbon\CarbonInterface;

/**
 * Cancela pedidos parados: à espera da loja há demasiado tempo, ou à espera de
 * pagamento que não chegou. Os prazos vêm da configuração; sem prazo definido
 * não cancela nada (decisão comercial por tomar, nunca inventada).
 *
 * Cada cancelamento passa pela máquina de estados (actor: sistema), por isso
 * um pedido que mudou entretanto (a loja aceitou no último segundo) é
 * simplesmente ignorado.
 */
class OrderExpirationService
{
    public const STORE_TIMEOUT_REASON = 'A loja não respondeu a tempo.';

    public const PAYMENT_TIMEOUT_REASON = 'O pagamento não foi concluído a tempo.';

    public function __construct(
        private readonly OrderTransitionService $transitions,
        private readonly PlatformSettings $settings,
    ) {}

    /**
     * @return array{store: int, payment: int}
     */
    public function run(?CarbonInterface $now = null): array
    {
        $now ??= now();

        return [
            'store' => $this->expire(
                OrderStatus::PendingPartner,
                $this->settings->int(SettingKey::StoreAcceptTimeoutMinutes),
                self::STORE_TIMEOUT_REASON,
                [],
                $now,
            ),
            'payment' => $this->expire(
                OrderStatus::AwaitingPayment,
                $this->settings->int(SettingKey::PaymentTimeoutMinutes),
                self::PAYMENT_TIMEOUT_REASON,
                ['payment_status' => PaymentStatus::Expired],
                $now,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function expire(OrderStatus $status, mixed $minutes, string $reason, array $attributes, CarbonInterface $now): int
    {
        if (! is_int($minutes) || $minutes < 1) {
            return 0;
        }

        $cancelled = 0;

        Order::query()
            ->where('status', $status->value)
            ->where('placed_at', '<=', $now->copy()->subMinutes($minutes))
            ->orderBy('id')
            ->chunkById(100, function ($orders) use ($reason, $attributes, &$cancelled): void {
                foreach ($orders as $order) {
                    try {
                        $updated = $this->transitions->transition($order, OrderStatus::Cancelled, OrderActor::System, null, $reason, $attributes);
                    } catch (ApiException) {
                        continue; // mudou entretanto: já não está parado
                    }

                    OrderAutoCancelled::dispatch($updated, $reason);
                    $cancelled++;
                }
            });

        return $cancelled;
    }
}
