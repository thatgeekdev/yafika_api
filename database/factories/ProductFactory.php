<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'store_category_id' => null,
            'name' => fake()->unique()->words(3, true),
            'description' => fake()->sentence(),
            'price_minor' => fake()->numberBetween(5, 90) * 1000, // 50,00 a 900,00 MZN
            'currency' => 'MZN',
            'image_path' => null,
            'is_available' => true,
            'sort_order' => 0,
        ];
    }

    public function soldOut(): static
    {
        return $this->state(fn () => ['is_available' => false]);
    }
}
