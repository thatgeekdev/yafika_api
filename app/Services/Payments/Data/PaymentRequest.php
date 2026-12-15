<?php

namespace App\Services\Payments\Data;

/**
 * O que se pede a um fornecedor para cobrar. O telefone completo só serve para
 * esta chamada: nunca se guarda nem se regista.
 */
final readonly class PaymentRequest
{
    public function __construct(
        public string $reference,
        public int $amountMinor,
        public string $currency,
        public ?string $payerPhone = null,
    ) {}
}
