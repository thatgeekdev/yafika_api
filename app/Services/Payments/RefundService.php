<?php

namespace App\Services\Payments;

use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\ApiException;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\Ledger\LedgerPostingService;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reembolsos de pagamentos electrónicos, feitos pela administração.
 *
 * - O valor reembolsável é o pago menos o que já foi (ou está a ser) reembolsado.
 * - O pedido de reembolso é gravado antes de falar com o fornecedor, e a chamada ao
 *   fornecedor fica fora da transacção da base de dados.
 * - Idempotente por (pagamento, chave): repetir devolve o mesmo reembolso.
 * - Reembolso total anula também o lançamento do razão (compensatório, nunca edição).
 * - Numerário não passa por aqui: devolve-se à mão (409 manual_refund_required).
 */
class RefundService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly AuditLogger $audit,
        private readonly LedgerPostingService $ledger,
    ) {}

    /**
     * @return array{refund: Refund, replayed: bool}
     */
    public function refund(User $admin, Payment $payment, ?int $amountMinor, string $reason, string $key): array
    {
        $prepared = DB::transaction(function () use ($payment, $amountMinor, $reason, $key, $admin): array {
            /** @var Payment $locked */
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            $existing = Refund::query()->where('payment_id', $locked->id)->where('idempotency_key', $key)->first();

            // Sem valor, "o que resta": numa repetição o que resta já mudou, por isso compara-se só o motivo.
            $hash = fn (int $amount): string => hash('sha256', $locked->id.'|'.$amount.'|'.$reason);

            if ($existing !== null) {
                $same = $amountMinor === null
                    ? $existing->reason === $reason
                    : $existing->request_hash === $hash($amountMinor);

                if (! $same) {
                    throw new ApiException('idempotency_key_reused', 'Esta chave já foi usada com outro pedido.', 409);
                }

                return [$existing, true, $locked];
            }

            if ($locked->provider === 'cash') {
                throw new ApiException('manual_refund_required', 'Pagamentos em numerário são devolvidos manualmente.', 409);
            }

            if ($locked->status !== PaymentAttemptStatus::Paid) {
                throw new ApiException('payment_not_refundable', 'Só se reembolsa um pagamento confirmado.', 409);
            }

            $remaining = $this->remaining($locked);
            $amountMinor ??= $remaining;

            if ($amountMinor <= 0) {
                throw new ApiException('refund_exceeds_paid', 'Não há valor por reembolsar.', 422, ['remaining_minor' => 0]);
            }

            if ($amountMinor > $remaining) {
                throw new ApiException(
                    'refund_exceeds_paid',
                    'O valor excede o que ainda pode ser reembolsado.',
                    422,
                    ['remaining_minor' => $remaining],
                );
            }

            $refund = Refund::query()->create([
                'payment_id' => $locked->id,
                'order_id' => $locked->order_id,
                'requested_by' => $admin->id,
                'amount_minor' => $amountMinor,
                'currency' => $locked->currency,
                'status' => 'pending',
                'reason' => $reason,
                'idempotency_key' => $key,
                'request_hash' => $hash($amountMinor),
            ]);

            return [$refund, false, $locked];
        });

        [$refund, $replayed, $locked] = $prepared;

        if ($replayed) {
            return ['refund' => $refund, 'replayed' => true];
        }

        try {
            $result = $this->gateways->byProvider($locked->provider)?->refund($locked, $refund->amount_minor, $reason);
        } catch (Throwable) {
            $result = null;
        }

        if ($result === null) {
            $failureCode = 'provider_unavailable';
        } elseif (! $result->succeeded) {
            $failureCode = $result->failureCode ?? 'refused_by_provider';
        } else {
            $failureCode = null;
        }

        if ($result === null || $failureCode !== null) {
            $refund->update(['status' => 'failed', 'failure_code' => $failureCode]);

            throw new ApiException('provider_refund_failed', 'O fornecedor não conseguiu fazer o reembolso. Tente de novo.', 502, [
                'refund_id' => $refund->id,
            ]);
        }

        DB::transaction(function () use ($refund, $locked, $result, $admin): void {
            $refund->update(['status' => 'succeeded', 'provider_reference' => $result->providerReference]);

            $order = $locked->order()->lockForUpdate()->firstOrFail();
            $refunded = (int) Refund::query()->where('payment_id', $locked->id)->where('status', 'succeeded')->sum('amount_minor');
            $full = $refunded >= $locked->amount_minor;

            $order->update(['payment_status' => $full ? PaymentStatus::Refunded : PaymentStatus::PartiallyRefunded]);

            if ($full) {
                $this->ledger->reverseOrder($order, 'Reembolso total');
            }

            $this->audit->record('payment.refunded', $locked, [], [
                'refund_id' => $refund->id,
                'amount_minor' => $refund->amount_minor,
                'reason' => $refund->reason,
                'total_refunded_minor' => $refunded,
            ], $admin);
        });

        return ['refund' => $refund->refresh(), 'replayed' => false];
    }

    /** O que ainda se pode devolver: pago − reembolsos concluídos ou em curso. */
    public function remaining(Payment $payment): int
    {
        $used = (int) Refund::query()->where('payment_id', $payment->id)->whereIn('status', ['pending', 'succeeded'])->sum('amount_minor');

        return max(0, $payment->amount_minor - $used);
    }
}
