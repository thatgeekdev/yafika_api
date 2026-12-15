<?php

namespace Database\Factories;

use App\Enums\PartnerStatus;
use App\Models\Partner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Partner>
 */
class PartnerFactory extends Factory
{
    protected $model = Partner::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'nuit' => null,
            'status' => PartnerStatus::Active->value,
            'commission_bps' => null,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => PartnerStatus::Pending->value]);
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['status' => PartnerStatus::Suspended->value]);
    }
}
