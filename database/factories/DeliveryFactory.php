<?php

namespace Database\Factories;

use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Crypt;

/**
 * @extends Factory<Delivery>
 */
class DeliveryFactory extends Factory
{
    protected $model = Delivery::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'status' => DeliveryStatus::Unassigned,
            'code_encrypted' => Crypt::encryptString('4821'),
        ];
    }

    public function assignedTo(User $courier): static
    {
        return $this->state(fn () => [
            'courier_id' => $courier->id,
            'status' => DeliveryStatus::Assigned,
            'assigned_at' => now(),
        ]);
    }

    public function withStatus(DeliveryStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
