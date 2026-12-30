<?php

namespace Database\Factories;

use App\Enums\StoreMemberRole;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StoreMember>
 */
class StoreMemberFactory extends Factory
{
    protected $model = StoreMember::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'user_id' => User::factory(),
            'role' => StoreMemberRole::Owner->value,
        ];
    }

    public function staff(): static
    {
        return $this->state(fn () => ['role' => StoreMemberRole::Staff->value]);
    }
}
