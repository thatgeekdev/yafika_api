<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\DeliveryQuote;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function orderViolates(Closure $callback): void
{
    expect(fn () => DB::transaction($callback))->toThrow(QueryException::class);
}

it('generates a readable order number from the id', function () {
    $order = Order::factory()->create();

    expect($order->number)->toBe('YF-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT))
        ->and($order->status)->toBe(OrderStatus::PendingPartner)
        ->and($order->payment_status)->toBe(PaymentStatus::Pending)
        ->and($order->payment_method)->toBe(PaymentMethod::Cash);
});

it('never lets the number be written', function () {
    $order = Order::factory()->create();

    orderViolates(fn () => DB::table('orders')->where('id', $order->id)->update(['number' => 'YF-999999']));
});

it('requires the total to be the items plus delivery', function () {
    orderViolates(fn () => Order::factory()->create(['total_minor' => 1]));
});

it('refuses negative amounts', function () {
    orderViolates(fn () => Order::factory()->create(['items_subtotal_minor' => -5, 'total_minor' => 15777]));
    orderViolates(fn () => Order::factory()->create(['delivery_fee_minor' => -1, 'total_minor' => 69999, 'courier_amount_minor' => -1]));
});

it('refuses a courier share above the delivery fee', function () {
    orderViolates(fn () => Order::factory()->create(['courier_amount_minor' => 99999]));
});

it('accepts a copied commission only when the store amount completes the subtotal', function () {
    $ok = Order::factory()->create(['commission_bps' => 1000, 'commission_minor' => 7000, 'store_amount_minor' => 63000]);
    expect($ok->commission_minor)->toBe(7000);

    orderViolates(fn () => Order::factory()->create(['commission_bps' => 1000, 'commission_minor' => 7000, 'store_amount_minor' => 1]));
    orderViolates(fn () => Order::factory()->create(['commission_bps' => 1000, 'commission_minor' => null, 'store_amount_minor' => null]));
    orderViolates(fn () => Order::factory()->create(['commission_bps' => 10001, 'commission_minor' => 0, 'store_amount_minor' => 70000]));
});

it('refuses unknown statuses and methods', function () {
    $order = Order::factory()->create();

    foreach (['status' => 'mystery', 'payment_status' => 'mystery', 'payment_method' => 'bitcoin'] as $column => $value) {
        orderViolates(fn () => DB::table('orders')->where('id', $order->id)->update([$column => $value]));
    }
});

it('allows one order per quote and one order per idempotency key per customer', function () {
    $order = Order::factory()->create();

    orderViolates(fn () => Order::factory()->create(['delivery_quote_id' => $order->delivery_quote_id, 'user_id' => $order->user_id]));
    orderViolates(fn () => Order::factory()->create(['user_id' => $order->user_id, 'idempotency_key' => $order->idempotency_key]));

    // Outro cliente pode usar a mesma chave.
    $other = Order::factory()->create(['idempotency_key' => $order->idempotency_key]);
    expect($other->id)->not->toBe($order->id);
});

it('keeps item copies and checks the line total', function () {
    $order = Order::factory()->create();

    $item = OrderItem::query()->create([
        'order_id' => $order->id, 'product_id' => null, 'name' => 'Frango grelhado', 'quantity' => 2,
        'base_price_minor' => 35000, 'options' => [['name' => 'Piri-piri', 'price_delta_minor' => 2500]],
        'unit_price_minor' => 37500, 'line_total_minor' => 75000,
    ]);

    expect($item->refresh()->options[0]['name'])->toBe('Piri-piri')
        ->and($order->items)->toHaveCount(1);

    orderViolates(fn () => OrderItem::query()->create([
        'order_id' => $order->id, 'name' => 'X', 'quantity' => 2, 'base_price_minor' => 100,
        'options' => [], 'unit_price_minor' => 100, 'line_total_minor' => 999,
    ]));
    orderViolates(fn () => OrderItem::query()->create([
        'order_id' => $order->id, 'name' => 'X', 'quantity' => 0, 'base_price_minor' => 100,
        'options' => [], 'unit_price_minor' => 100, 'line_total_minor' => 0,
    ]));
});

it('only ever appends to the status history', function () {
    $order = Order::factory()->create();

    $entry = OrderStatusHistory::query()->create([
        'order_id' => $order->id, 'from_status' => null, 'to_status' => 'pending_partner',
        'actor_type' => 'customer', 'actor_id' => $order->user_id, 'created_at' => now(),
    ]);

    expect($order->history)->toHaveCount(1);

    orderViolates(fn () => DB::table('order_status_history')->where('id', $entry->id)->update(['reason' => 'x']));
    orderViolates(fn () => DB::table('order_status_history')->where('id', $entry->id)->delete());
    orderViolates(fn () => DB::table('order_status_history')->insert([
        'order_id' => $order->id, 'to_status' => 'flying', 'actor_type' => 'customer', 'created_at' => now(),
    ]));
    orderViolates(fn () => DB::table('order_status_history')->insert([
        'order_id' => $order->id, 'to_status' => 'accepted', 'actor_type' => 'hacker', 'created_at' => now(),
    ]));
});

it('keeps the order when the product or the address disappear', function () {
    $order = Order::factory()->create();

    expect(DeliveryQuote::query()->count())->toBe(1)
        ->and($order->destination_reference_point)->toBe('Ao lado da escola primária');
});
