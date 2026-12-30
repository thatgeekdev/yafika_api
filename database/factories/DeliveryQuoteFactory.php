<?php

namespace Database\Factories;

use App\Models\DeliveryPricingRule;
use App\Models\DeliveryQuote;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Valores só para testes.
 *
 * @extends Factory<DeliveryQuote>
 */
class DeliveryQuoteFactory extends Factory
{
    protected $model = DeliveryQuote::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'store_id' => Store::factory(),
            'address_id' => null,
            'delivery_pricing_rule_id' => DeliveryPricingRule::factory()->published(),
            'currency' => 'MZN',
            'destination_latitude' => -19.85,
            'destination_longitude' => 34.85,
            'destination_neighborhood' => 'Macúti',
            'destination_reference_point' => 'Ao lado da escola primária',
            'destination_instructions' => null,
            'distance_m' => 2224,
            'items' => [[
                'product_id' => null, 'name' => 'Frango grelhado', 'quantity' => 2,
                'base_price_minor' => 35000, 'options' => [], 'unit_price_minor' => 35000, 'line_total_minor' => 70000,
            ]],
            'delivery_breakdown' => [
                'rule_id' => 1, 'rule_version' => 1, 'currency' => 'MZN', 'straight_line_m' => 2224, 'effective_m' => 2891,
                'lines' => [['code' => 'base_fee', 'amount_minor' => 10000], ['code' => 'distance_fee', 'amount_minor' => 5782]],
                'subtotal_minor' => 15782, 'adjustment' => null, 'fee_minor' => 15782,
                'courier_earning_minor' => 12626, 'platform_minor' => 3156,
            ],
            'items_subtotal_minor' => 70000,
            'delivery_fee_minor' => 15782,
            'total_minor' => 85782,
            'expires_at' => now()->addMinutes(10),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subMinute()]);
    }
}
