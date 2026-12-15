<?php

namespace App\Services\Delivery;

use App\Enums\DeliveryStatus;
use App\Enums\NotificationType;
use App\Enums\OfferStatus;
use App\Enums\PaymentMethod;
use App\Enums\SettingKey;
use App\Exceptions\ApiException;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\Admin\PlatformSettings;
use App\Services\Notifications\NotificationService;
use Illuminate\Support\Facades\DB;

/**
 * Despacho manual: o operador escolhe o entregador e envia a oferta.
 */
class DispatchService
{
    public function __construct(
        private readonly DeliveryService $deliveries,
        private readonly AuditLogger $audit,
        private readonly CashControlService $cash,
        private readonly PlatformSettings $settings,
        private readonly NotificationService $notifications,
    ) {}

    public function offer(User $operator, Delivery $delivery, User $courier): DeliveryOffer
    {
        return DB::transaction(function () use ($operator, $delivery, $courier): DeliveryOffer {
            /** @var Delivery $locked */
            $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== DeliveryStatus::Unassigned) {
                throw new ApiException('delivery_not_unassigned', 'Esta entrega já tem oferta ou entregador.', 409);
            }

            $this->assertAvailable($courier);

            // Numerário a mais nas mãos do entregador: só recebe entregas já pagas.
            if ($locked->order->payment_method === PaymentMethod::Cash && $this->cash->wouldExceedLimit($courier, $locked->order->total_minor)) {
                throw new ApiException('cash_limit_reached', 'Este entregador atingiu o limite de numerário. Tem de entregar o dinheiro antes de receber novas entregas em numerário.', 422);
            }

            $offer = DeliveryOffer::query()->create([
                'delivery_id' => $locked->id,
                'courier_id' => $courier->id,
                'offered_by' => $operator->id,
                'status' => OfferStatus::Pending,
                'expires_at' => now()->addSeconds((int) $this->settings->int(SettingKey::OfferTtlSeconds)),
            ]);

            $this->deliveries->apply($locked, DeliveryStatus::Offered);

            // Sem morada nem telefone: o entregador só vê isso depois de aceitar.
            $this->notifications->notifyUser($courier->id, NotificationType::OfferReceived, [
                'seconds' => (int) $this->settings->int(SettingKey::OfferTtlSeconds),
            ], ['offer_id' => $offer->id, 'delivery_id' => $locked->id]);

            $this->audit->record('delivery.offered', $locked, [], ['courier_id' => $courier->id, 'offer_id' => $offer->id], $operator);

            return $offer;
        });
    }

    /**
     * Um entregador só recebe oferta se estiver aprovado, online, livre e sem outra oferta à espera.
     */
    public function assertAvailable(User $courier): void
    {
        if (! $courier->canReceiveDeliveries()) {
            throw new ApiException('courier_not_available', 'Este entregador não pode receber entregas.', 422);
        }

        $presence = CourierPresence::query()->find($courier->id);

        if ($presence === null || ! $presence->is_online) {
            throw new ApiException('courier_not_available', 'Este entregador está offline.', 422);
        }

        $busy = Delivery::query()
            ->where('courier_id', $courier->id)
            ->whereIn('status', DeliveryStatus::activeValues())
            ->exists();

        $hasOffer = DeliveryOffer::query()
            ->where('courier_id', $courier->id)
            ->where('status', OfferStatus::Pending->value)
            ->where('expires_at', '>', now())
            ->exists();

        if ($busy || $hasOffer) {
            throw new ApiException('courier_not_available', 'Este entregador já está ocupado.', 422);
        }
    }
}
