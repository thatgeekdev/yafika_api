<?php

namespace App\Services\Orders;

use App\Enums\NotificationType;
use App\Enums\OrderActor;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RoleName;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\Delivery\DeliveryService;
use App\Services\DirectPayments\DirectPaymentService;
use App\Services\Notifications\NotificationService;
use Illuminate\Support\Facades\DB;

/**
 * Aplica uma mudança de estado a um pedido, dentro de uma transacção:
 * bloqueia a linha, lê o estado actual, valida a transição e quem a faz,
 * actualiza as datas e acrescenta ao histórico.
 */
class OrderTransitionService
{
    public function __construct(
        private readonly OrderStateMachine $machine,
        private readonly DeliveryService $deliveries,
        private readonly NotificationService $notifications,
        private readonly DirectPaymentService $direct,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  Campos extra do pedido (por exemplo estimated_prep_minutes)
     */
    public function transition(
        Order $order,
        OrderStatus $to,
        OrderActor $actorType,
        ?User $actor = null,
        ?string $reason = null,
        array $attributes = [],
    ): Order {
        return DB::transaction(function () use ($order, $to, $actorType, $actor, $reason, $attributes): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $this->assertActor($locked, $actorType, $actor);

            $from = $locked->status;

            if (! $this->machine->isAllowed($from, $to, $actorType)) {
                throw new ApiException(
                    'invalid_order_transition',
                    $this->machine->exists($from, $to)
                        ? 'Não tem permissão para fazer esta alteração ao pedido.'
                        : 'Esta alteração já não é possível neste estado do pedido.',
                    409,
                    ['from' => $from->value, 'to' => $to->value],
                );
            }

            if ($to === OrderStatus::Accepted) {
                $this->direct->assertCanAccept($locked);
            }

            $reason = $reason !== null ? trim($reason) : null;

            if ($this->machine->requiresReason($to) && ($reason === null || $reason === '')) {
                throw new ApiException('reason_required', 'Indique o motivo.', 422, ['to' => $to->value]);
            }

            $now = now();

            $locked->forceFill($attributes);
            $locked->status = $to;

            match ($to) {
                OrderStatus::Accepted => $locked->accepted_at = $now,
                OrderStatus::ReadyForPickup => $locked->ready_at = $now,
                OrderStatus::Completed => $locked->completed_at = $now,
                OrderStatus::Cancelled, OrderStatus::Rejected => $locked->cancelled_at = $now,
                default => null,
            };

            // Um pedido cancelado ou recusado sem nada cobrado deixa o pagamento sem efeito.
            // Se já estava pago, o reembolso é um passo próprio (Fase 5): o estado fica como está.
            if (in_array($to, [OrderStatus::Cancelled, OrderStatus::Rejected], true) && $locked->payment_status === PaymentStatus::Pending) {
                $locked->payment_status = PaymentStatus::Cancelled;
            }

            $locked->save();

            // A loja aceitou: nasce a entrega. Pedido cancelado: a entrega acaba também.
            if ($to === OrderStatus::Accepted) {
                $this->deliveries->createForOrder($locked);
            } elseif ($to === OrderStatus::Cancelled) {
                $this->deliveries->cancelForOrder($locked);
            }

            OrderStatusHistory::query()->create([
                'order_id' => $locked->id,
                'from_status' => $from,
                'to_status' => $to,
                'actor_type' => $actorType->value,
                'actor_id' => $actor?->id,
                'reason' => $reason === '' ? null : $reason,
                'created_at' => $now,
            ]);

            $this->notify($locked, $to, $actorType);

            return $locked;
        });
    }

    /**
     * Quem precisa de saber, sabe: o cliente de cada passo (menos do que ele próprio fez),
     * e a loja quando chega um pedido para aceitar.
     */
    private function notify(Order $order, OrderStatus $to, OrderActor $actor): void
    {
        $data = ['order_id' => $order->id];
        $params = ['number' => $order->number];

        if ($to === OrderStatus::PendingPartner) {
            $this->notifications->notifyStore($order->store_id, NotificationType::StoreNewOrder, $params, $data);

            return;
        }

        $type = match ($to) {
            OrderStatus::Accepted => NotificationType::OrderAccepted,
            OrderStatus::Rejected => NotificationType::OrderRejected,
            OrderStatus::ReadyForPickup => NotificationType::OrderReady,
            OrderStatus::Completed => NotificationType::OrderDelivered,
            OrderStatus::Cancelled => $actor === OrderActor::Customer ? null : NotificationType::OrderCancelled,
            default => null,
        };

        if ($type !== null) {
            $this->notifications->notifyUser($order->user_id, $type, $params, $data);
        }
    }

    /**
     * Confirma que a pessoa pode agir como o tipo de actor que diz ser.
     */
    private function assertActor(Order $order, OrderActor $type, ?User $user): void
    {
        $allowed = match ($type) {
            OrderActor::System => $user === null,
            OrderActor::Customer => $user !== null && $user->id === $order->user_id,
            OrderActor::Partner => $user !== null && $user->storeMemberships()->where('store_id', $order->store_id)->exists(),
            OrderActor::Operator => $user !== null && $user->hasAnyRole([RoleName::Operador->value, RoleName::Admin->value]),
        };

        if (! $allowed) {
            throw new ApiException('invalid_order_transition', 'Não tem permissão para fazer esta alteração ao pedido.', 409);
        }
    }
}
