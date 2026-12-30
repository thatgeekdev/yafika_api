<?php

namespace App\Services\Delivery;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Exceptions\ApiException;
use App\Models\Delivery;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Passos do entregador na própria entrega: chegou à loja, levantou, chegou ao destino.
 * A conclusão (com código) e a falha estão em DeliveryCompletionService.
 */
class CourierProgressService
{
    public function __construct(private readonly DeliveryService $deliveries) {}

    public function arrivedAtStore(User $courier, int $deliveryId): Delivery
    {
        return $this->advance($courier, $deliveryId, DeliveryStatus::AtStore);
    }

    public function pickedUp(User $courier, int $deliveryId): Delivery
    {
        return $this->advance($courier, $deliveryId, DeliveryStatus::PickedUp);
    }

    public function arrivedAtDestination(User $courier, int $deliveryId): Delivery
    {
        return $this->advance($courier, $deliveryId, DeliveryStatus::AtDestination);
    }

    public function active(User $courier): ?Delivery
    {
        return Delivery::query()
            ->with(['order.store', 'order.customer'])
            ->where('courier_id', $courier->id)
            ->whereIn('status', DeliveryStatus::activeValues())
            ->first();
    }

    private function advance(User $courier, int $deliveryId, DeliveryStatus $to): Delivery
    {
        return DB::transaction(function () use ($courier, $deliveryId, $to): Delivery {
            /** @var Delivery|null $delivery */
            $delivery = Delivery::query()
                ->where('courier_id', $courier->id)
                ->whereKey($deliveryId)
                ->lockForUpdate()
                ->first();

            if ($delivery === null) {
                throw new ApiException('delivery_not_found', 'Entrega não encontrada.', 404);
            }

            if ($to === DeliveryStatus::PickedUp && $delivery->order->status !== OrderStatus::ReadyForPickup) {
                // Só se levanta o que a loja já marcou como pronto.
                throw new ApiException('order_not_ready', 'A loja ainda não marcou o pedido como pronto.', 409);
            }

            $this->deliveries->apply($delivery, $to);

            return $delivery;
        });
    }
}
