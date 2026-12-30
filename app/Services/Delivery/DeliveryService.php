<?php

namespace App\Services\Delivery;

use App\Enums\DeliveryFailureReason;
use App\Enums\DeliveryStatus;
use App\Enums\NotificationType;
use App\Enums\OfferStatus;
use App\Exceptions\ApiException;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\Order;
use App\Services\Notifications\NotificationService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Cria e faz avançar a entrega de um pedido. Todas as mudanças passam por
 * transition(), que bloqueia a linha, valida o passo e regista a hora.
 */
class DeliveryService
{
    public function __construct(
        private readonly DeliveryStateMachine $machine,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Cria a entrega quando a loja aceita o pedido. Chamar duas vezes devolve a mesma.
     */
    public function createForOrder(Order $order): Delivery
    {
        return DB::transaction(function () use ($order): Delivery {
            $open = Delivery::query()
                ->where('order_id', $order->id)
                ->whereNotIn('status', [DeliveryStatus::Delivered->value, DeliveryStatus::Failed->value, DeliveryStatus::Cancelled->value])
                ->lockForUpdate()
                ->first();

            if ($open !== null) {
                return $open;
            }

            return Delivery::query()->create([
                'order_id' => $order->id,
                'status' => DeliveryStatus::Unassigned,
                'code_encrypted' => Crypt::encryptString($this->newCode()),
                'code_expires_at' => now()->addHours((int) config('delivery.code_ttl_hours')),
            ]);
        });
    }

    /**
     * O pedido foi cancelado: a entrega em curso (se houver) também.
     */
    public function cancelForOrder(Order $order): void
    {
        $delivery = Delivery::query()
            ->where('order_id', $order->id)
            ->whereNotIn('status', [DeliveryStatus::Delivered->value, DeliveryStatus::Failed->value, DeliveryStatus::Cancelled->value])
            ->first();

        if ($delivery !== null) {
            $this->transition($delivery, DeliveryStatus::Cancelled);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes  Campos extra (courier_id, failure_reason...)
     */
    public function transition(Delivery $delivery, DeliveryStatus $to, array $attributes = []): Delivery
    {
        return DB::transaction(function () use ($delivery, $to, $attributes): Delivery {
            /** @var Delivery $locked */
            $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();

            $this->apply($locked, $to, $attributes);

            return $locked;
        });
    }

    /**
     * Aplica a transição a uma entrega que o chamador já bloqueou.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function apply(Delivery $locked, DeliveryStatus $to, array $attributes = []): void
    {
        $from = $locked->status;

        if (! $this->machine->canMove($from, $to)) {
            throw new ApiException(
                'invalid_delivery_transition',
                'Este passo já não é possível neste estado da entrega.',
                409,
                ['from' => $from->value, 'to' => $to->value],
            );
        }

        $now = now();

        $locked->forceFill($attributes);
        $locked->status = $to;

        match ($to) {
            DeliveryStatus::Offered => $locked->offered_at = $now,
            DeliveryStatus::Assigned => $locked->assigned_at = $now,
            DeliveryStatus::AtStore => $locked->arrived_store_at = $now,
            DeliveryStatus::PickedUp => $locked->picked_up_at = $now,
            DeliveryStatus::AtDestination => $locked->arrived_destination_at = $now,
            DeliveryStatus::Delivered => $locked->delivered_at = $now,
            DeliveryStatus::Failed => $locked->failed_at = $now,
            DeliveryStatus::Cancelled => $locked->cancelled_at = $now,
            DeliveryStatus::Unassigned => $this->release($locked),
        };

        if ($to === DeliveryStatus::Failed && $locked->failure_reason === null) {
            $locked->failure_reason = DeliveryFailureReason::Other;
        }

        $locked->save();

        // O cliente sabe quando o pedido sai da loja.
        if ($to === DeliveryStatus::PickedUp) {
            $order = $locked->order;
            $this->notifications->notifyUser($order->user_id, NotificationType::OrderPickedUp, ['number' => $order->number], ['order_id' => $order->id]);
        }

        // Uma oferta pendente não sobrevive a uma entrega cancelada.
        if ($to === DeliveryStatus::Cancelled) {
            DeliveryOffer::query()
                ->where('delivery_id', $locked->id)
                ->where('status', OfferStatus::Pending->value)
                ->update(['status' => OfferStatus::Cancelled->value, 'responded_at' => $now, 'updated_at' => $now]);
        }
    }

    /**
     * Código de 4 dígitos de um gerador seguro.
     */
    private function newCode(): string
    {
        return str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Volta à fila: sem entregador e sem as horas da tentativa anterior.
     */
    private function release(Delivery $locked): void
    {
        $locked->courier_id = null;
        $locked->assigned_at = null;
        $locked->arrived_store_at = null;
        $locked->offered_at = null;
    }
}
