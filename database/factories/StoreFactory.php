<?php

namespace Database\Factories;

use App\Models\City;
use App\Models\Partner;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Store>
 */
class StoreFactory extends Factory
{
    protected $model = Store::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'partner_id' => Partner::factory(),
            'city_id' => City::factory()->active(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 99999),
            'description' => fake()->sentence(),
            'address_line' => fake()->streetAddress(),
            'latitude' => -19.8436,
            'longitude' => 34.8389,
            'phone' => '+258841000000',
            'logo_path' => null,
            'is_published' => true,
            'is_paused' => false,
        ];
    }

    public function unpublished(): static
    {
        return $this->state(fn () => ['is_published' => false]);
    }

    public function paused(): static
    {
        return $this->state(fn () => ['is_paused' => true]);
    }
}
