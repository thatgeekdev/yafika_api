<?php

namespace App\Services\Payments;

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\Data\PaymentRequest;
use App\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Inicia o pagamento electrónico de um pedido que aguarda pagamento.
 *
 * Fluxo: cria a tentativa ("created") dentro de uma transacção, chama o
 * fornecedor fora dela (uma chamada de rede nunca segura uma transacção
 * aberta) e guarda a referência ("pending"). Se o fornecedor falhar, a
 * tentativa fica "failed" e o cliente pode tentar de novo.
 *
 * Idempotente por (pedido, Idempotency-Key): repetir devolve a mesma tentativa.
 */
class PaymentInitiationService
{
    public function __construct(private readonly PaymentGatewayManager $gateways) {}

    /**
     * @return array{payment: Payment, replayed: bool}
     */
    public function initiate(User $user, Order $order, string $idempotencyKey, ?string $phone): array
    {
        $payerPhone = PhoneNumber::normalize($phone ?? $user->phone);

        if ($payerPhone === null) {
            throw new ApiException('payer_phone_required', 'Indique o número de telemóvel que vai pagar.', 422);
        }

        $hash = hash('sha256', json_encode([$order->id, $payerPhone], JSON_THROW_ON_ERROR));

        $existing = Payment::query()->where('order_id', $order->id)->where('idempotency_key', $idempotencyKey)->first();
        if ($existing !== null) {
            return $this->replay($existing, $hash);
        }

        $gateway = $this->gateways->for($order->payment_method);

        if ($order->payment_method === PaymentMethod::Cash || $gateway === null) {
            throw new ApiException('payment_not_required', 'Este pedido não tem pagamento electrónico para iniciar.', 409);
        }

        try {
            $payment = DB::transaction(function () use ($order, $idempotencyKey, $hash, $payerPhone, $gateway): Payment {
                /** @var Order $locked */
                $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

                $this->assertCanPay($locked);

                $payment = new Payment;
                $payment->forceFill([
                    'order_id' => $locked->id,
                    'method' => $locked->payment_method,
                    'provider' => $gateway->provider(),
                    'idempotency_key' => $idempotencyKey,
                    'request_hash' => $hash,
                    'amount_minor' => $locked->total_minor,
                    'currency' => $locked->currency,
                    'status' => PaymentAttemptStatus::Created,
                    'payer_hint' => PhoneNumber::mask($payerPhone),
                ])->save();

                $locked->forceFill(['payment_status' => PaymentStatus::Pending])->save();

                return $payment;
            });
        } catch (UniqueConstraintViolationException) {
            // Duas chamadas iguais ao mesmo tempo: a outra criou a tentativa.
            $winner = Payment::query()->where('order_id', $order->id)->where('idempotency_key', $idempotencyKey)->first();

            if ($winner === null) {
                throw new ApiException('payment_in_progress', 'Já existe um pagamento em curso para este pedido.', 409);
            }

            return $this->replay($winner, $hash);
        }

        // Fora da transacção: a chamada de rede pode demorar.
        try {
            $started = $gateway->initiate(new PaymentRequest($order->number, $payment->amount_minor, $payment->currency, $payerPhone));
        } catch (Throwable $e) {
            // Sem número, sem corpo da resposta: só o tipo de erro.
            Log::warning('Fornecedor de pagamentos indisponível ao iniciar.', ['payment_id' => $payment->id, 'error' => $e::class]);

            $payment->forceFill(['status' => PaymentAttemptStatus::Failed, 'failure_code' => 'provider_unreachable'])->save();
            $order->forceFill(['payment_status' => PaymentStatus::Failed])->save();

            throw new ApiException('provider_unavailable', 'Não foi possível contactar o serviço de pagamento. Tente de novo.', 502);
        }

        $payment->forceFill([
            'status' => $started->status === PaymentAttemptStatus::Created ? PaymentAttemptStatus::Pending : $started->status,
            'provider_reference' => $started->providerReference,
            'failure_code' => $started->failureCode,
        ])->save();

        return ['payment' => $payment->refresh(), 'replayed' => false];
    }

    /**
     * @return array{payment: Payment, replayed: bool}
     */
    private function replay(Payment $payment, string $hash): array
    {
        if ($payment->request_hash === null || ! hash_equals($payment->request_hash, $hash)) {
            throw new ApiException('idempotency_key_reused', 'Esta chave já foi usada para um pagamento diferente.', 422);
        }

        return ['payment' => $payment, 'replayed' => true];
    }

    private function assertCanPay(Order $order): void
    {
        if ($order->status !== OrderStatus::AwaitingPayment) {
            throw new ApiException(
                'order_not_payable',
                $order->status === OrderStatus::Cancelled ? 'Este pedido foi cancelado.' : 'Este pedido já não aguarda pagamento.',
                409,
            );
        }

        $open = Payment::query()->where('order_id', $order->id)->whereIn('status', [PaymentAttemptStatus::Created->value, PaymentAttemptStatus::Pending->value])->exists();

        if ($open) {
            throw new ApiException('payment_in_progress', 'Já existe um pagamento em curso para este pedido. Confirme-o no telemóvel.', 409);
        }

        if (Payment::query()->where('order_id', $order->id)->where('status', PaymentAttemptStatus::Paid->value)->exists()) {
            throw new ApiException('payment_already_paid', 'Este pedido já está pago.', 409);
        }
    }
}
