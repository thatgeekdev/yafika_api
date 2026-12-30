<?php

namespace App\Contracts;

use App\Models\Payment;
use App\Services\Payments\Data\GatewayPayment;
use App\Services\Payments\Data\GatewayRefund;
use App\Services\Payments\Data\PaymentRequest;
use App\Services\Payments\Data\WebhookEvent;

/**
 * O que a Yafika precisa de um fornecedor de pagamentos. A lógica de negócio
 * só conhece esta interface; cada fornecedor (M-Pesa, e-Mola, cartão) é um
 * adaptador que traduz os seus estados para os nossos.
 */
interface PaymentGateway
{
    /** Nome curto guardado em payments.provider (por exemplo "fake", "cash"). */
    public function provider(): string;

    /** Pede ao fornecedor para iniciar a cobrança. */
    public function initiate(PaymentRequest $request): GatewayPayment;

    /** Consulta o estado actual no fornecedor (reconciliação e "já pagou?"). */
    public function status(Payment $payment): GatewayPayment;

    /** Devolve dinheiro (total ou parcial). */
    public function refund(Payment $payment, int $amountMinor, string $reason): GatewayRefund;

    /**
     * Interpreta e verifica um webhook. Devolve nulo se o corpo não se percebe;
     * com `authentic` falso se a verificação falhou.
     *
     * @param  array<string, string>  $headers  Cabeçalhos em minúsculas
     */
    public function parseWebhook(string $rawBody, array $headers): ?WebhookEvent;
}
