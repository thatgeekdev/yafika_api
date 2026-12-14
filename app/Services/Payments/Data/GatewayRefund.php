<?php

namespace App\Services\Payments\Data;

final readonly class GatewayRefund
{
    public function __construct(
        public bool $succeeded,
        public ?string $providerReference,
        public ?string $failureCode = null,
    ) {}
}
