<?php

namespace Database\Factories;

use App\Models\OptionGroup;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OptionGroup>
 */
class OptionGroupFactory extends Factory
{
    protected $model = OptionGroup::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'name' => 'Extras',
            'min_select' => 0,
            'max_select' => 3,
            'sort_order' => 0,
        ];
    }

    public function required(int $max = 1): static
    {
        return $this->state(fn () => ['min_select' => 1, 'max_select' => $max]);
    }
}
