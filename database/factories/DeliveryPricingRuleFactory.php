<?php

namespace Database\Factories;

use App\Enums\PricingRuleStatus;
use App\Models\DeliveryPricingRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Valores APENAS para testes. Não são a tarifa da Yafika: essa é decidida
 * pela administração e publicada no painel.
 *
 * @extends Factory<DeliveryPricingRule>
 */
class DeliveryPricingRuleFactory extends Factory
{
    protected $model = DeliveryPricingRule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'version' => (int) (DeliveryPricingRule::query()->max('version') ?? 0) + 1,
            'status' => PricingRuleStatus::Draft,
            'currency' => 'MZN',
            'base_fee_minor' => 10000,       // 100,00 (teste)
            'per_km_minor' => 2000,          // 20,00/km (teste)
            'distance_factor_bps' => 13000,  // ×1,30 (teste)
            'min_fee_minor' => 15000,
            'max_fee_minor' => 50000,
            'courier_share_bps' => 8000,
            'valid_from' => null,
            'published_at' => null,
        ];
    }

    public function published(?\DateTimeInterface $validFrom = null): static
    {
        return $this->state(fn () => [
            'status' => PricingRuleStatus::Published,
            'valid_from' => $validFrom ?? now()->subDay(),
            'published_at' => now()->subDay(),
        ]);
    }
}
