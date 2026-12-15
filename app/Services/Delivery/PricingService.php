<?php

namespace App\Services\Delivery;

use App\Models\DeliveryPricingRule;
use App\Support\Geo\Distance;

/**
 * Calcula a tarifa de entrega aplicando uma regra. Não tem valores próprios:
 * tudo vem da regra recebida. Só faz aritmética inteira.
 *
 * Fórmula e arredondamentos (meio arredonda para cima, sempre):
 *   1. distância em linha recta (Haversine), arredondada ao metro;
 *   2. distância efectiva = distância × factor_bps / 10 000, ao metro;
 *   3. parte da distância = distância efectiva (m) × valor_por_km / 1 000, ao centavo;
 *   4. subtotal = taxa base + parte da distância;
 *   5. tarifa = subtotal limitado ao intervalo [mínimo, máximo];
 *   6. ganho do entregador = tarifa × parte_do_entregador_bps / 10 000, ao centavo;
 *      o resto fica com a plataforma (a soma é sempre exactamente a tarifa).
 */
class PricingService
{
    public function quote(
        DeliveryPricingRule $rule,
        float $fromLatitude,
        float $fromLongitude,
        float $toLatitude,
        float $toLongitude,
    ): DeliveryPrice {
        $straight = (int) round(Distance::metres($fromLatitude, $fromLongitude, $toLatitude, $toLongitude));

        return $this->forDistance($rule, $straight);
    }

    public function forDistance(DeliveryPricingRule $rule, int $straightLineMetres): DeliveryPrice
    {
        $straightLineMetres = max(0, $straightLineMetres);

        $effective = intdiv($straightLineMetres * $rule->distance_factor_bps + 5000, 10000);
        $distanceFee = intdiv($effective * $rule->per_km_minor + 500, 1000);
        $subtotal = $rule->base_fee_minor + $distanceFee;

        $fee = $subtotal;
        $adjustment = null;

        if ($subtotal < $rule->min_fee_minor) {
            $fee = $rule->min_fee_minor;
            $adjustment = 'min_fee_applied';
        } elseif ($subtotal > $rule->max_fee_minor) {
            $fee = $rule->max_fee_minor;
            $adjustment = 'max_fee_applied';
        }

        $courier = intdiv($fee * $rule->courier_share_bps + 5000, 10000);

        return new DeliveryPrice(
            ruleId: $rule->id,
            ruleVersion: $rule->version,
            currency: $rule->currency,
            straightLineMetres: $straightLineMetres,
            effectiveMetres: $effective,
            baseFeeMinor: $rule->base_fee_minor,
            distanceFeeMinor: $distanceFee,
            subtotalMinor: $subtotal,
            feeMinor: $fee,
            adjustment: $adjustment,
            courierEarningMinor: $courier,
            platformMinor: $fee - $courier,
        );
    }
}
