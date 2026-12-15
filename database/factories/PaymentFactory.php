<?php

namespace Database\Factories;

use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'method' => PaymentMethod::Mpesa,
            'provider' => 'fake',
            'provider_reference' => 'FAKE-'.Str::upper(Str::random(12)),
            'idempotency_key' => (string) Str::uuid(),
            'request_hash' => hash('sha256', (string) Str::uuid()),
            'amount_minor' => 85782,
            'currency' => 'MZN',
            'status' => PaymentAttemptStatus::Pending,
            'payer_hint' => '+258 84 *** 4567',
        ];
    }

    public function paid(): static
    {
        return $this->state(fn () => ['status' => PaymentAttemptStatus::Paid, 'paid_at' => now()]);
    }

    public function withStatus(PaymentAttemptStatus $status): static
    {
        return $this->state(fn () => ['status' => $status, 'paid_at' => $status === PaymentAttemptStatus::Paid ? now() : null]);
    }
}
