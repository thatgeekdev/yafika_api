<?php

namespace Database\Factories;

use App\Models\Store;
use App\Models\StoreHourException;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StoreHourException>
 */
class StoreHourExceptionFactory extends Factory
{
    protected $model = StoreHourException::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'date' => '2026-12-25',
            'is_closed' => true,
            'opens_at' => null,
            'closes_at' => null,
            'reason' => 'Feriado',
        ];
    }

    public function specialHours(string $opens, string $closes): static
    {
        return $this->state(fn () => [
            'is_closed' => false,
            'opens_at' => $opens,
            'closes_at' => $closes,
        ]);
    }
}
