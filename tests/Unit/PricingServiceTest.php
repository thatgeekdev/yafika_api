<?php

use App\Models\DeliveryPricingRule;
use App\Services\Delivery\PricingService;

/**
 * Valores só para estes testes (não são a tarifa da Yafika).
 */
function testRule(array $overrides = []): DeliveryPricingRule
{
    $rule = new DeliveryPricingRule(array_merge([
        'version' => 3, 'currency' => 'MZN', 'base_fee_minor' => 10000, 'per_km_minor' => 2000,
        'distance_factor_bps' => 13000, 'min_fee_minor' => 15000, 'max_fee_minor' => 50000, 'courier_share_bps' => 8000,
    ], $overrides));
    $rule->id = 7;

    return $rule;
}

it('applies base fee, per-km fee and the distance correction factor', function () {
    // 5 000 m × 1,30 = 6 500 m efectivos → 6,5 km × 2 000 = 13 000; + 10 000 = 23 000.
    $price = (new PricingService)->forDistance(testRule(), 5000);

    expect($price->effectiveMetres)->toBe(6500)
        ->and($price->distanceFeeMinor)->toBe(13000)
        ->and($price->subtotalMinor)->toBe(23000)
        ->and($price->feeMinor)->toBe(23000)
        ->and($price->adjustment)->toBeNull();
});

it('raises the fee to the minimum', function () {
    // 500 m → 650 m → 1 300 + 10 000 = 11 300 < 15 000.
    $price = (new PricingService)->forDistance(testRule(), 500);

    expect($price->subtotalMinor)->toBe(11300)
        ->and($price->feeMinor)->toBe(15000)
        ->and($price->adjustment)->toBe('min_fee_applied');
});

it('caps the fee at the maximum', function () {
    // 40 km → 52 km × 2 000 = 104 000 + 10 000.
    $price = (new PricingService)->forDistance(testRule(), 40000);

    expect($price->subtotalMinor)->toBe(114000)
        ->and($price->feeMinor)->toBe(50000)
        ->and($price->adjustment)->toBe('max_fee_applied');
});

it('charges the base fee (or the minimum) for zero distance', function () {
    $price = (new PricingService)->forDistance(testRule(), 0);

    expect($price->distanceFeeMinor)->toBe(0)
        ->and($price->subtotalMinor)->toBe(10000)
        ->and($price->feeMinor)->toBe(15000);

    expect((new PricingService)->forDistance(testRule(['min_fee_minor' => 0]), 0)->feeMinor)->toBe(10000);
});

it('treats a negative distance as zero', function () {
    expect((new PricingService)->forDistance(testRule(), -50)->straightLineMetres)->toBe(0);
});

it('rounds half up at each documented step', function () {
    // factor 1,5 sobre 3 m = 4,5 → 5 m efectivos (meio para cima).
    $price = (new PricingService)->forDistance(testRule(['distance_factor_bps' => 15000, 'min_fee_minor' => 0]), 3);
    expect($price->effectiveMetres)->toBe(5);

    // 1 m × 2 000/km = 2 centavos exactos; 250 m × 2 = 0,5 centavos → 1 (meio para cima).
    $rule = testRule(['distance_factor_bps' => 10000, 'per_km_minor' => 2, 'min_fee_minor' => 0, 'base_fee_minor' => 0]);
    expect((new PricingService)->forDistance($rule, 250)->distanceFeeMinor)->toBe(1)
        ->and((new PricingService)->forDistance($rule, 249)->distanceFeeMinor)->toBe(0);
});

it('splits the fee so courier plus platform is exactly the fee', function (int $share, int $distance) {
    $price = (new PricingService)->forDistance(testRule(['courier_share_bps' => $share]), $distance);

    expect($price->courierEarningMinor + $price->platformMinor)->toBe($price->feeMinor)
        ->and($price->courierEarningMinor)->toBeGreaterThanOrEqual(0)
        ->and($price->platformMinor)->toBeGreaterThanOrEqual(0);
})->with([
    [8000, 5000], [3333, 1234], [0, 4000], [10000, 4000], [6667, 777],
]);

it('computes the courier earning from the share', function () {
    // fee 23 000 × 80 % = 18 400.
    $price = (new PricingService)->forDistance(testRule(), 5000);

    expect($price->courierEarningMinor)->toBe(18400)
        ->and($price->platformMinor)->toBe(4600);
});

it('uses coordinates through Haversine and records the rule version', function () {
    // 0,01° de latitude ≈ 1 112 m.
    $price = (new PricingService)->quote(testRule(), -19.83, 34.85, -19.84, 34.85);

    expect($price->straightLineMetres)->toBeBetween(1110, 1114)
        ->and($price->ruleId)->toBe(7)
        ->and($price->ruleVersion)->toBe(3)
        ->and($price->currency)->toBe('MZN');
});

it('exposes the line-by-line detail as integers', function () {
    $detail = (new PricingService)->forDistance(testRule(), 5000)->toArray();

    expect($detail['lines'])->toBe([
        ['code' => 'base_fee', 'amount_minor' => 10000],
        ['code' => 'distance_fee', 'amount_minor' => 13000],
    ])->and($detail['fee_minor'])->toBe(23000)->and($detail['rule_version'])->toBe(3);
});
