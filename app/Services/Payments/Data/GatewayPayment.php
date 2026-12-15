<?php

namespace App\Services\Payments\Data;

use App\Enums\PaymentAttemptStatus;

/**
 * Estado de um pagamento, já traduzido para os estados internos.
 */
final readonly class GatewayPayment
{
    public function __construct(
        public PaymentAttemptStatus $status,
        public ?string $providerReference,
        public ?string $failureCode = null,
    ) {}
}
