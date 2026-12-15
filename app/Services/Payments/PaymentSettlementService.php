<?php

namespace App\Services\Payments;

use App\Enums\NotificationType;
use App\Enums\OrderActor;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Notifications\NotificationService;
use App\Services\Orders\OrderTransitionService;
use Illuminate\Support\Facades\DB;

/**
 * O único sítio onde o resultado de um pagamento (vindo de um webhook, da
 * reconciliação ou da consulta) muda o pagamento e o pedido. Corre numa
 * transacção com as linhas bloqueadas, por isso dois eventos ao mesmo tempo
 * não se atropelam.
 *
 * Regras:
 * - "pago" é definitivo: nada o desfaz por aqui (reembolsos têm fluxo próprio);
 * - confirma montante e moeda antes de marcar como pago;
 * - "pago" tardio (depois de falhado ou expirado) é aceite, porque o dinheiro entrou:
 *   se o pedido já foi cancelado, fica pago num pedido cancelado, que é o sinal para reembolsar;
 * - um pagamento pago move o pedido de "aguarda pagamento" para a loja.
 */
class PaymentSettlementService
{
    public const APPLIED = 'applied';

    public const IGNORED_FINAL = 'ignored_final';

    public const IGNORED_UNCHANGED = 'ignored_unchanged';

    public const AMOUNT_MISMATCH = 'amount_mismatch';

    public const CURRENCY_MISMATCH = 'currency_mismatch';

    public function __construct(
        private readonly OrderTransitionService $transitions,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @return string Um dos resultados acima (guarda-se em payment_events.outcome)
     */
    public function apply(int $paymentId, PaymentAttemptStatus $new, ?int $amountMinor = null, ?string $currency = null, ?string $failureCode = null): string
    {
        return DB::transaction(function () use ($paymentId, $new, $amountMinor, $currency, $failureCode): string {
            /** @var Payment $payment */
            $payment = Payment::query()->whereKey($paymentId)->lockForUpdate()->firstOrFail();
            /** @var Order $order */
            $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();

            $payment->last_checked_at = now();

            if ($payment->status === PaymentAttemptStatus::Paid) {
                $payment->save();

                return self::IGNORED_FINAL;
            }

            if ($new === $payment->status) {
                $payment->save();

                return self::IGNORED_UNCHANGED;
            }

            if ($new === PaymentAttemptStatus::Paid) {
                if ($amountMinor !== null && $amountMinor !== $payment->amount_minor) {
                    $payment->save();

                    return self::AMOUNT_MISMATCH;
                }

                if ($currency !== null && strtoupper($currency) !== $payment->currency) {
                    $payment->save();

                    return self::CURRENCY_MISMATCH;
                }

                return $this->markPaid($payment, $order);
            }

            // Falhado, expirado ou cancelado: só mexe em tentativas ainda não terminadas.
            if ($payment->status->isFinal()) {
                $payment->save();

                return self::IGNORED_FINAL;
            }

            if ($new === PaymentAttemptStatus::Pending || $new === PaymentAttemptStatus::Created) {
                $payment->save();

                return self::IGNORED_UNCHANGED;
            }

            $payment->forceFill(['status' => $new, 'failure_code' => $failureCode])->save();

            $order->payment_status = match ($new) {
                PaymentAttemptStatus::Expired => PaymentStatus::Expired,
                PaymentAttemptStatus::Cancelled => PaymentStatus::Cancelled,
                default => PaymentStatus::Failed,
            };
            $order->save();

            // Falhou ou expirou: o cliente pode tentar de novo (não avisa quem cancelou).
            if ($new !== PaymentAttemptStatus::Cancelled) {
                $this->notifications->notifyUser($order->user_id, NotificationType::PaymentFailed, ['number' => $order->number], ['order_id' => $order->id]);
            }

            return self::APPLIED;
        });
    }

    private function markPaid(Payment $payment, Order $order): string
    {
        $payment->forceFill(['status' => PaymentAttemptStatus::Paid, 'paid_at' => now(), 'failure_code' => null])->save();

        $order->payment_status = PaymentStatus::Paid;
        $order->save();

        // Pago a tempo: a loja passa a ver o pedido. Se o pedido já foi cancelado, fica como está (reembolso).
        if ($order->status === OrderStatus::AwaitingPayment) {
            $this->transitions->transition($order, OrderStatus::PendingPartner, OrderActor::System);
        }

        return self::APPLIED;
    }
}
