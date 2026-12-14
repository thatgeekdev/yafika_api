<?php

namespace App\Services\Delivery;

use App\Enums\DeliveryStatus;
use App\Enums\OfferStatus;
use App\Exceptions\ApiException;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Despacho manual: o operador escolhe o entregador e envia a oferta.
 */
class DispatchService
{
    public function __construct(
        private readonly DeliveryService $deliveries,
        private readonly AuditLogger $audit,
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

            $offer = DeliveryOffer::query()->create([
                'delivery_id' => $locked->id,
                'courier_id' => $courier->id,
                'offered_by' => $operator->id,
                'status' => OfferStatus::Pending,
                'expires_at' => now()->addSeconds((int) config('delivery.offer_ttl_seconds')),
            ]);

            $this->deliveries->apply($locked, DeliveryStatus::Offered);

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
