<?php

namespace App\Services\Delivery;

/**
 * Resultado do cálculo da tarifa de entrega, com o detalhe linha a linha.
 * Tudo em centavos inteiros; a distância em metros inteiros.
 */
final readonly class DeliveryPrice
{
    public function __construct(
        public int $ruleId,
        public int $ruleVersion,
        public string $currency,
        public int $straightLineMetres,
        public int $effectiveMetres,
        public int $baseFeeMinor,
        public int $distanceFeeMinor,
        public int $subtotalMinor,
        public int $feeMinor,
        public ?string $adjustment,
        public int $courierEarningMinor,
        public int $platformMinor,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'rule_id' => $this->ruleId,
            'rule_version' => $this->ruleVersion,
            'currency' => $this->currency,
            'straight_line_m' => $this->straightLineMetres,
            'effective_m' => $this->effectiveMetres,
            'lines' => [
                ['code' => 'base_fee', 'amount_minor' => $this->baseFeeMinor],
                ['code' => 'distance_fee', 'amount_minor' => $this->distanceFeeMinor],
            ],
            'subtotal_minor' => $this->subtotalMinor,
            'adjustment' => $this->adjustment,
            'fee_minor' => $this->feeMinor,
            'courier_earning_minor' => $this->courierEarningMinor,
            'platform_minor' => $this->platformMinor,
        ];
    }
}
