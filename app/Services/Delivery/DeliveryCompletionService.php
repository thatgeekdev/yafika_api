<?php

namespace App\Services\Delivery;

use App\Enums\DeliveryFailureReason;
use App\Enums\DeliveryStatus;
use App\Enums\OrderActor;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\ApiException;
use App\Models\Delivery;
use App\Models\Payment;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\DirectPayments\DirectPaymentService;
use App\Services\Ledger\LedgerPostingService;
use App\Services\Orders\OrderTransitionService;
use App\Services\Payments\PaymentSettlementService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Fecho da entrega: confirmação com o código do cliente, ou falha com motivo.
 *
 * O código nunca é escrito em registos, auditoria ou mensagens de erro.
 */
class DeliveryCompletionService
{
    public function __construct(
        private readonly DeliveryService $deliveries,
        private readonly DeliveryStateMachine $machine,
        private readonly OrderTransitionService $orders,
        private readonly PaymentSettlementService $payments,
        private readonly LedgerPostingService $ledger,
        private readonly AuditLogger $audit,
        private readonly DirectPaymentService $direct,
    ) {}

    public function complete(User $courier, int $deliveryId, string $code): Delivery
    {
        // Dentro da transacção só se decide; os erros lançam-se depois do commit,
        // para que a tentativa falhada fique contada.
        $outcome = DB::transaction(function () use ($courier, $deliveryId, $code): array {
            $delivery = $this->lockOwn($courier, $deliveryId);

            if ($delivery->code_locked_at !== null) {
                return ['error' => 'code_locked'];
            }

            if (! $this->machine->canMove($delivery->status, DeliveryStatus::Delivered)) {
                return ['error' => 'invalid_delivery_transition', 'from' => $delivery->status->value];
            }

            if (! $this->codeMatches($delivery, $code)) {
                $delivery->code_attempts++;

                if ($delivery->code_attempts >= (int) config('delivery.code_max_attempts')) {
                    $delivery->code_locked_at = now();
                }

                $delivery->save();

                return ['error' => $delivery->code_locked_at !== null ? 'code_locked' : 'code_invalid', 'left' => max(0, (int) config('delivery.code_max_attempts') - $delivery->code_attempts)];
            }

            $this->deliveries->apply($delivery, DeliveryStatus::Delivered);
            $this->settle($delivery, $courier);

            return ['ok' => $delivery->id];
        });

        if (isset($outcome['error'])) {
            throw match ($outcome['error']) {
                'code_locked' => new ApiException('code_locked', 'Demasiadas tentativas. Contacte a Yafika para desbloquear a entrega.', 423),
                'code_invalid' => new ApiException('code_invalid', 'Código errado. Peça o código ao cliente.', 422, ['attempts_left' => $outcome['left']]),
                default => new ApiException('invalid_delivery_transition', 'Chegue ao destino antes de confirmar a entrega.', 409, ['from' => $outcome['from']]),
            };
        }

        $delivery = Delivery::query()->with('order')->findOrFail($outcome['ok']);

        $this->postLedger($delivery);

        return $delivery;
    }

    public function fail(User $courier, int $deliveryId, DeliveryFailureReason $reason, ?string $note): Delivery
    {
        return DB::transaction(function () use ($courier, $deliveryId, $reason, $note): Delivery {
            $delivery = $this->lockOwn($courier, $deliveryId);

            $this->deliveries->apply($delivery, DeliveryStatus::Failed, [
                'failure_reason' => $reason,
                'failure_note' => $note !== null ? mb_substr(trim($note), 0, 500) : null,
            ]);

            // O pedido não muda sozinho: o operador decide (nova tentativa, devolução, reembolso).
            $this->audit->record('delivery.failed', $delivery, [], ['reason' => $reason->value], $courier);

            return $delivery;
        });
    }

    /**
     * O operador desbloqueia o código depois de falar com o cliente.
     */
    public function unlockCode(User $operator, Delivery $delivery): Delivery
    {
        return DB::transaction(function () use ($operator, $delivery): Delivery {
            /** @var Delivery $locked */
            $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();

            $this->audit->record('delivery.code_unlocked', $locked, ['attempts' => $locked->code_attempts], [], $operator);

            $locked->forceFill(['code_attempts' => 0, 'code_locked_at' => null])->save();

            return $locked;
        });
    }

    /**
     * Lança no razão os pedidos concluídos que ainda não foram lançados (por exemplo, sem comissão na altura).
     */
    public function postPendingLedger(): int
    {
        $posted = 0;

        Delivery::query()
            ->with('order')
            ->where('status', DeliveryStatus::Delivered->value)
            ->whereDoesntHave('order.ledgerEntries')
            ->get()
            ->each(function (Delivery $delivery) use (&$posted): void {
                $posted += $this->postLedger($delivery) ? 1 : 0;
            });

        return $posted;
    }

    private function postLedger(Delivery $delivery): bool
    {
        try {
            return $this->ledger->postOrderCompleted($delivery->order, $delivery->courier_id) !== null;
        } catch (ApiException $e) {
            // Sem comissão definida, o lançamento espera; o comando ledger:post-pending repete-o.
            Log::warning('Lançamento financeiro adiado.', ['order_id' => $delivery->order_id, 'code' => $e->errorCode]);

            return false;
        }
    }

    /**
     * Pedido concluído e, se era em numerário, pago.
     */
    private function settle(Delivery $delivery, User $courier): void
    {
        $order = $delivery->order;

        $this->orders->transition($order, OrderStatus::Completed, OrderActor::System);

        // Pagamento directo: a taxa de entrega foi cobrada ao cliente, emite-se o comprovativo.
        $this->direct->confirmDelivery($order, $courier);

        if ($order->payment_method === PaymentMethod::Cash) {
            $payment = Payment::query()
                ->where('order_id', $order->id)
                ->where('method', PaymentMethod::Cash->value)
                ->where('status', '!=', PaymentAttemptStatus::Paid->value)
                ->first();

            if ($payment !== null) {
                $this->payments->apply($payment->id, PaymentAttemptStatus::Paid, $payment->amount_minor, $payment->currency);
            }
        }
    }

    private function lockOwn(User $courier, int $deliveryId): Delivery
    {
        /** @var Delivery|null $delivery */
        $delivery = Delivery::query()
            ->with('order')
            ->where('courier_id', $courier->id)
            ->whereKey($deliveryId)
            ->lockForUpdate()
            ->first();

        if ($delivery === null) {
            throw new ApiException('delivery_not_found', 'Entrega não encontrada.', 404);
        }

        return $delivery;
    }

    private function codeMatches(Delivery $delivery, string $given): bool
    {
        if ($delivery->code_encrypted === null) {
            return false;
        }

        // Comparação em tempo constante.
        return hash_equals(Crypt::decryptString($delivery->code_encrypted), $given);
    }
}
