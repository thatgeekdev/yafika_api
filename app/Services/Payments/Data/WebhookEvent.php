<?php

namespace App\Services\Payments\Data;

use App\Enums\PaymentAttemptStatus;

/**
 * Um evento do fornecedor já interpretado. `authentic` diz se a assinatura (ou
 * o mecanismo do fornecedor) foi verificada; um evento não autêntico fica
 * guardado mas nunca altera nada.
 */
final readonly class WebhookEvent
{
    /**
     * @param  array<string, mixed>  $payload  Sem dados sensíveis (sem números completos nem segredos)
     */
    public function __construct(
        public string $providerEventId,
        public string $type,
        public ?string $providerReference,
        public ?int $amountMinor,
        public ?string $currency,
        public ?PaymentAttemptStatus $status,
        public bool $authentic,
        public array $payload,
    ) {}
}
