<?php

use App\Enums\DeliveryStatus;
use App\Enums\OfferStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->operator = User::factory()->create()->assignRole(RoleName::Operador->value);
    $this->admin = User::factory()->create()->assignRole(RoleName::Admin->value);
    Sanctum::actingAs($this->operator);
});

function paidMpesaOrder(OrderStatus $status = OrderStatus::Accepted): Order
{
    $order = Order::factory()->create([
        'status' => $status, 'payment_method' => PaymentMethod::Mpesa, 'payment_status' => PaymentStatus::Paid,
        'items_subtotal_minor' => 90000, 'delivery_fee_minor' => 10000, 'total_minor' => 100000, 'courier_amount_minor' => 8000,
    ]);
    Payment::factory()->create([
        'order_id' => $order->id, 'method' => PaymentMethod::Mpesa, 'amount_minor' => 100000,
        'currency' => $order->currency, 'status' => PaymentAttemptStatus::Paid, 'paid_at' => now(),
    ]);

    return $order;
}

it('cancels an order the customer can no longer cancel, with the reason and the audit trail', function () {
    $order = Order::factory()->create(['status' => OrderStatus::Preparing]);
    Delivery::factory()->create(['order_id' => $order->id]);

    $this->postJson("/api/v1/admin/orders/{$order->id}/cancel", ['reason' => 'Loja sem ingredientes'])
        ->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.refund_pending', false);

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and(Delivery::query()->where('order_id', $order->id)->value('status'))->toBe(DeliveryStatus::Cancelled)
        ->and(AuditLog::query()->where('action', 'order.cancelled_by_operator')->where('actor_id', $this->operator->id)->exists())->toBeTrue();
});

it('requires a reason and refuses a finished order', function () {
    $order = Order::factory()->create(['status' => OrderStatus::Preparing]);
    $this->postJson("/api/v1/admin/orders/{$order->id}/cancel", [])->assertStatus(422);
    $this->postJson("/api/v1/admin/orders/{$order->id}/cancel", ['reason' => 'x'])->assertStatus(422);

    $done = Order::factory()->create(['status' => OrderStatus::Completed]);
    $this->postJson("/api/v1/admin/orders/{$done->id}/cancel", ['reason' => 'Engano'])
        ->assertStatus(409)->assertJsonPath('error.code', 'invalid_order_transition');
});

it('leaves the refund to the administration when an operator cancels a paid order', function () {
    $order = paidMpesaOrder();

    $this->postJson("/api/v1/admin/orders/{$order->id}/cancel", ['reason' => 'Loja fechou', 'refund' => true])
        ->assertOk()->assertJsonPath('data.refunded', false)->assertJsonPath('data.refund_pending', true);

    expect(Refund::query()->count())->toBe(0);
});

it('refunds in full when an administrator cancels a paid order', function () {
    config(['payments.default_provider' => 'fake']);
    $order = paidMpesaOrder();
    Sanctum::actingAs($this->admin);

    $response = $this->postJson("/api/v1/admin/orders/{$order->id}/cancel", ['reason' => 'Loja fechou', 'refund' => true])->assertOk();

    expect($response->json('data.refunded'))->toBeTrue()
        ->and(Refund::query()->where('order_id', $order->id)->value('amount_minor'))->toBe(100000);
});

it('takes a delivery from the courier and puts it back in the queue', function () {
    $courier = approvedCourier();
    $delivery = Delivery::factory()->assignedTo($courier)->create();

    $this->postJson("/api/v1/admin/deliveries/{$delivery->id}/reassign", ['reason' => 'Mota avariada'])->assertOk()
        ->assertJsonPath('data.status', 'unassigned');

    expect($delivery->fresh()->courier_id)->toBeNull()
        ->and(AuditLog::query()->where('action', 'delivery.reassigned')->exists())->toBeTrue();
});

it('reassigns straight to another courier and cancels the pending offer of the first', function () {
    $first = approvedCourier();
    $second = approvedCourier();
    CourierPresence::query()->create(['user_id' => $second->id, 'is_online' => true, 'online_since' => now()]);
    $delivery = Delivery::factory()->create(['status' => DeliveryStatus::Offered]);
    $oldOffer = DeliveryOffer::query()->create(['delivery_id' => $delivery->id, 'courier_id' => $first->id, 'expires_at' => now()->addMinute()]);

    $this->postJson("/api/v1/admin/deliveries/{$delivery->id}/reassign", ['reason' => 'Sem resposta', 'courier_id' => $second->id])->assertOk()
        ->assertJsonPath('data.status', 'offered');

    expect($oldOffer->fresh()->status)->toBe(OfferStatus::Cancelled)
        ->and(DeliveryOffer::query()->where('courier_id', $second->id)->where('status', 'pending')->exists())->toBeTrue();
});

it('does not take a delivery away once the order was picked up', function () {
    $delivery = Delivery::factory()->assignedTo(approvedCourier())->create(['status' => DeliveryStatus::PickedUp]);

    $this->postJson("/api/v1/admin/deliveries/{$delivery->id}/reassign", ['reason' => 'Teste'])
        ->assertStatus(409)->assertJsonPath('error.code', 'invalid_delivery_transition');
});

it('marks a delivery as failed with a reason, and refuses a closed one', function () {
    $delivery = Delivery::factory()->assignedTo(approvedCourier())->create(['status' => DeliveryStatus::PickedUp]);

    $this->postJson("/api/v1/admin/deliveries/{$delivery->id}/mark-failed", ['reason' => 'other'])->assertStatus(422);
    $this->postJson("/api/v1/admin/deliveries/{$delivery->id}/mark-failed", ['reason' => 'other', 'note' => 'Entregador sem resposta'])
        ->assertOk()->assertJsonPath('data.status', 'failed');

    expect(AuditLog::query()->where('action', 'delivery.marked_failed')->exists())->toBeTrue();

    $this->postJson("/api/v1/admin/deliveries/{$delivery->id}/mark-failed", ['reason' => 'customer_absent'])
        ->assertStatus(409)->assertJsonPath('error.code', 'delivery_already_closed');
});

it('is only for the team', function () {
    Sanctum::actingAs(approvedCourier());

    $this->postJson('/api/v1/admin/orders/1/cancel', ['reason' => 'abc'])->assertForbidden();
    $this->postJson('/api/v1/admin/deliveries/1/reassign', ['reason' => 'abc'])->assertForbidden();
    $this->postJson('/api/v1/admin/deliveries/1/mark-failed', ['reason' => 'other'])->assertForbidden();
});
