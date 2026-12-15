<?php

namespace Database\Factories;

use App\Models\Store;
use App\Models\StoreHour;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StoreHour>
 */
class StoreHourFactory extends Factory
{
    protected $model = StoreHour::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'day_of_week' => 1,
            'opens_at' => '08:00:00',
            'closes_at' => '20:00:00',
        ];
    }
}
