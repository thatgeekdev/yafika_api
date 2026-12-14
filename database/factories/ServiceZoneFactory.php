<?php

namespace Database\Factories;

use App\Models\City;
use App\Models\ServiceZone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceZone>
 */
class ServiceZoneFactory extends Factory
{
    protected $model = ServiceZone::class;

    /**
     * Quadrado de ≈ 11 km de lado à volta do centro da Beira.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'city_id' => City::factory(),
            'name' => 'Beira centro',
            'polygon' => [
                'type' => 'Polygon',
                'coordinates' => [[
                    [34.80, -19.88], [34.90, -19.88], [34.90, -19.78], [34.80, -19.78], [34.80, -19.88],
                ]],
            ],
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
