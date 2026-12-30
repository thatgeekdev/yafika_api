<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\DeliveryQuote;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Valores só para testes.
 *
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // A cotação vem primeiro: o cliente, a loja e a regra copiam-se dela.
            'delivery_quote_id' => DeliveryQuote::factory(),
            'user_id' => fn (array $attributes) => DeliveryQuote::query()->findOrFail($attributes['delivery_quote_id'])->user_id,
            'store_id' => fn (array $attributes) => DeliveryQuote::query()->findOrFail($attributes['delivery_quote_id'])->store_id,
            'delivery_pricing_rule_id' => fn (array $attributes) => DeliveryQuote::query()->findOrFail($attributes['delivery_quote_id'])->delivery_pricing_rule_id,
            'status' => OrderStatus::PendingPartner,
            'payment_status' => PaymentStatus::Pending,
            'payment_method' => PaymentMethod::Cash,
            'currency' => 'MZN',
            'items_subtotal_minor' => 70000,
            'delivery_fee_minor' => 15782,
            'total_minor' => 85782,
            'commission_bps' => null,
            'commission_minor' => null,
            'store_amount_minor' => null,
            'courier_amount_minor' => 12626,
            'destination_latitude' => -19.85,
            'destination_longitude' => 34.85,
            'destination_neighborhood' => 'Macúti',
            'destination_reference_point' => 'Ao lado da escola primária',
            'destination_instructions' => null,
            'distance_m' => 2224,
            'customer_notes' => null,
            'idempotency_key' => (string) Str::uuid(),
            'request_hash' => hash('sha256', (string) Str::uuid()),
            'placed_at' => now(),
        ];
    }

    public function withStatus(OrderStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function configure(): static
    {
        // O número (YF-000123) é gerado pela base de dados: volta a ler o pedido para o ter.
        return $this->afterCreating(fn (Order $order) => $order->refresh());
    }
}
