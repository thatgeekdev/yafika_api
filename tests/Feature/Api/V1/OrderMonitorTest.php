<?php

use App\Enums\DeliveryStatus;
use App\Enums\OrderActor;
use App\Enums\OrderStatus;
use App\Enums\RoleName;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\Orders\OrderTransitionService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->operator = User::factory()->create()->assignRole(RoleName::Operador->value);
    Sanctum::actingAs($this->operator);
    config(['operations.late_after_minutes' => 30]);
});

it('lists the active orders only, oldest first, with the three states', function () {
    $first = Order::factory()->create(['status' => OrderStatus::PendingPartner, 'placed_at' => now()->subMinutes(5)]);
    $second = Order::factory()->create(['status' => OrderStatus::ReadyForPickup, 'placed_at' => now()->subMinutes(2)]);
    Delivery::factory()->create(['order_id' => $second->id, 'status' => DeliveryStatus::Unassigned]);
    Order::factory()->create(['status' => OrderStatus::Completed]);
    Order::factory()->create(['status' => OrderStatus::Cancelled]);

    $rows = $this->getJson('/api/v1/admin/orders')->assertOk()->json('data');

    expect(array_column($rows, 'id'))->toBe([$first->id, $second->id])
        ->and($rows[0]['status'])->toBe('pending_partner')
        ->and($rows[1]['delivery_status'])->toBe('unassigned')
        ->and($rows[0])->toHaveKeys(['payment_status', 'payment_method', 'store', 'total_minor', 'minutes_in_status', 'is_late']);
});

it('highlights an order stuck longer than the deadline, counting from the last status change', function () {
    $stuck = Order::factory()->create(['status' => OrderStatus::PendingPartner, 'placed_at' => now()->subMinutes(50)]);
    $fresh = Order::factory()->create(['status' => OrderStatus::PendingPartner, 'placed_at' => now()->subMinutes(10)]);
    // Pedido antigo mas que mudou de estado há pouco: não está parado.
    $moving = Order::factory()->create(['status' => OrderStatus::PendingPartner, 'placed_at' => now()->subMinutes(90)]);
    app(OrderTransitionService::class)->transition($moving, OrderStatus::Accepted, OrderActor::Operator, $this->operator);

    $rows = collect($this->getJson('/api/v1/admin/orders')->assertOk()->json('data'))->keyBy('id');

    expect($rows[$stuck->id]['is_late'])->toBeTrue()
        ->and($rows[$stuck->id]['minutes_in_status'])->toBeGreaterThanOrEqual(50)
        ->and($rows[$fresh->id]['is_late'])->toBeFalse()
        ->and($rows[$moving->id]['is_late'])->toBeFalse();

    $late = $this->getJson('/api/v1/admin/orders?late=1')->assertOk()->json('data');
    expect(array_column($late, 'id'))->toBe([$stuck->id]);
});

it('marks nothing as late while no deadline is set', function () {
    config(['operations.late_after_minutes' => null]);
    Order::factory()->create(['status' => OrderStatus::PendingPartner, 'placed_at' => now()->subDays(2)]);

    $response = $this->getJson('/api/v1/admin/orders')->assertOk()->assertJsonPath('meta.late_after_minutes', null);

    expect($response->json('data.0.is_late'))->toBeFalse();
    $this->getJson('/api/v1/admin/orders?late=1')->assertOk()->assertJsonCount(0, 'data');
});

it('filters by status and store', function () {
    $store = Store::factory()->create();
    $a = Order::factory()->create(['status' => OrderStatus::Preparing, 'store_id' => $store->id]);
    Order::factory()->create(['status' => OrderStatus::Preparing]);
    Order::factory()->create(['status' => OrderStatus::Accepted, 'store_id' => $store->id]);

    $byStore = array_column($this->getJson("/api/v1/admin/orders?store_id={$store->id}")->json('data'), 'id');
    $byStatus = $this->getJson("/api/v1/admin/orders?store_id={$store->id}&status[]=preparing")->json('data');

    expect($byStore)->toHaveCount(2)->and($byStatus)->toHaveCount(1)->and($byStatus[0]['id'])->toBe($a->id);
    $this->getJson('/api/v1/admin/orders?status[]=nonsense')->assertStatus(422);
});

it('shows the detail with the three states and the history', function () {
    $order = Order::factory()->create(['status' => OrderStatus::PendingPartner]);
    app(OrderTransitionService::class)->transition($order, OrderStatus::Accepted, OrderActor::Operator, $this->operator);

    $data = $this->getJson("/api/v1/admin/orders/{$order->id}")->assertOk()->json('data');

    expect($data['states'])->toHaveKeys(['order', 'payment', 'delivery'])
        ->and($data['states']['order'])->toBe('accepted')
        ->and($data['states']['delivery'])->toBe('unassigned')
        ->and($data['history'][0]['to'])->toBe('accepted')
        ->and($data['history'][0]['by'])->toBe('operator')
        ->and($data['customer']['phone'])->toBe($order->customer->phone)
        ->and($data['delivery']['code_locked'])->toBeFalse();
    $this->getJson('/api/v1/admin/orders/999999')->assertNotFound();
});

it('is only for the team', function () {
    foreach ([User::factory()->create(), approvedCourier(), User::factory()->create()->assignRole(RoleName::Parceiro->value)] as $user) {
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/admin/orders')->assertForbidden();
        $this->getJson('/api/v1/admin/orders/1')->assertForbidden();
    }
});
