<?php

namespace App\Services\Payments\Gateways;

use App\Contracts\PaymentGateway;
use App\Enums\PaymentAttemptStatus;
use App\Models\Payment;
use App\Services\Payments\Data\GatewayPayment;
use App\Services\Payments\Data\GatewayRefund;
use App\Services\Payments\Data\PaymentRequest;
use App\Services\Payments\Data\WebhookEvent;

/**
 * Numerário: não há fornecedor. O pagamento fica pendente até o entregador
 * cobrar na entrega; só a entrega o marca como pago. Não há webhooks nem
 * reembolso automático (devolver numerário é um acto manual registado).
 */
class CashGateway implements PaymentGateway
{
    public function provider(): string
    {
        return 'cash';
    }

    public function initiate(PaymentRequest $request): GatewayPayment
    {
        return new GatewayPayment(PaymentAttemptStatus::Pending, null);
    }

    public function status(Payment $payment): GatewayPayment
    {
        return new GatewayPayment($payment->status, $payment->provider_reference);
    }

    public function refund(Payment $payment, int $amountMinor, string $reason): GatewayRefund
    {
        return new GatewayRefund(false, null, 'manual_refund_required');
    }

    public function parseWebhook(string $rawBody, array $headers): ?WebhookEvent
    {
        return null;
    }
}
