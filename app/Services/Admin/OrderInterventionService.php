<?php

namespace App\Services\Admin;

use App\Enums\DeliveryFailureReason;
use App\Enums\DeliveryStatus;
use App\Enums\OfferStatus;
use App\Enums\OrderActor;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\ApiException;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Delivery\DeliveryService;
use App\Services\Delivery\DispatchService;
use App\Services\Orders\OrderTransitionService;
use App\Services\Payments\RefundService;
use Illuminate\Support\Facades\DB;

/**
 * O que o operador faz quando algo corre mal. Tudo fica na auditoria com o operador.
 */
class OrderInterventionService
{
    public function __construct(
        private readonly OrderTransitionService $orders,
        private readonly DeliveryService $deliveries,
        private readonly DispatchService $dispatch,
        private readonly RefundService $refunds,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Cancela o pedido em qualquer estado não terminado. Se estava pago e $refund, reembolsa tudo
     * (só quem pode reembolsar o consegue; senão fica para a administração).
     *
     * @return array{order: Order, refunded: bool, refund_pending: bool}
     */
    public function cancel(User $operator, Order $order, string $reason, bool $refund): array
    {
        $cancelled = DB::transaction(function () use ($operator, $order, $reason): Order {
            $result = $this->orders->transition($order, OrderStatus::Cancelled, OrderActor::Operator, $operator, $reason);

            $this->audit->record('order.cancelled_by_operator', $result, ['status' => $order->status->value], ['reason' => $reason], $operator);

            return $result;
        });

        $paid = $cancelled->payment_status === PaymentStatus::Paid;
        $refunded = false;

        if ($paid && $refund && $operator->can('payments.refund')) {
            $payment = Payment::query()
                ->where('order_id', $cancelled->id)
                ->where('status', PaymentAttemptStatus::Paid->value)
                ->latest('id')
                ->first();

            if ($payment !== null) {
                $this->refunds->refund($operator, $payment, null, $reason, 'cancel-order-'.$cancelled->id);
                $refunded = true;
            }
        }

        return [
            'order' => $cancelled->refresh(),
            'refunded' => $refunded,
            'refund_pending' => $paid && ! $refunded,
        ];
    }

    /**
     * Tira a entrega ao entregador e devolve-a à fila (ou oferece logo a outro). Só antes de o pedido ser levantado.
     */
    public function reassign(User $operator, Delivery $delivery, string $reason, ?User $newCourier = null): Delivery
    {
        $released = DB::transaction(function () use ($operator, $delivery, $reason): Delivery {
            /** @var Delivery $locked */
            $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            $previous = $locked->courier_id;

            $this->deliveries->apply($locked, DeliveryStatus::Unassigned);

            DeliveryOffer::query()
                ->where('delivery_id', $locked->id)
                ->where('status', OfferStatus::Pending->value)
                ->update(['status' => OfferStatus::Cancelled->value, 'responded_at' => now(), 'updated_at' => now()]);

            $this->audit->record('delivery.reassigned', $locked, ['courier_id' => $previous], ['reason' => $reason], $operator);

            return $locked;
        });

        if ($newCourier !== null) {
            $this->dispatch->offer($operator, $released, $newCourier);
        }

        return $released->refresh();
    }

    /**
     * Regista que a entrega falhou (por exemplo, o entregador desapareceu depois de levantar o pedido).
     */
    public function markFailed(User $operator, Delivery $delivery, DeliveryFailureReason $reason, ?string $note): Delivery
    {
        return DB::transaction(function () use ($operator, $delivery, $reason, $note): Delivery {
            /** @var Delivery $locked */
            $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->isFinal()) {
                throw new ApiException('delivery_already_closed', 'Esta entrega já está fechada.', 409);
            }

            $this->deliveries->apply($locked, DeliveryStatus::Failed, [
                'failure_reason' => $reason,
                'failure_note' => $note !== null ? mb_substr(trim($note), 0, 500) : null,
            ]);

            $this->audit->record('delivery.marked_failed', $locked, [], ['reason' => $reason->value], $operator);

            return $locked;
        });
    }
}
