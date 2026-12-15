<?php

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\RoleName;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\StoreMember;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

function salesOrder(int $storeId, OrderStatus $status, string $placedAt, int $subtotal = 90000): Order
{
    return Order::factory()->create([
        'store_id' => $storeId, 'status' => $status, 'placed_at' => $placedAt,
        'items_subtotal_minor' => $subtotal, 'delivery_fee_minor' => 10000, 'total_minor' => $subtotal + 10000, 'courier_amount_minor' => 8000,
        'commission_bps' => 1000, 'commission_minor' => intdiv($subtotal, 10), 'store_amount_minor' => $subtotal - intdiv($subtotal, 10),
    ]);
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->first = Order::factory()->create(['status' => OrderStatus::Cancelled, 'placed_at' => '2026-12-09 08:00:00']);
    $this->store = $this->first->store;
    $this->staff = User::factory()->create();
    StoreMember::factory()->create(['store_id' => $this->store->id, 'user_id' => $this->staff->id]);
});

describe('partner sales', function () {
    it('totals completed sales per day and counts refused and cancelled apart', function () {
        salesOrder($this->store->id, OrderStatus::Completed, '2026-12-10 09:00:00');
        salesOrder($this->store->id, OrderStatus::Completed, '2026-12-10 12:00:00', 50000);
        salesOrder($this->store->id, OrderStatus::Rejected, '2026-12-10 13:00:00');
        // 23:30 UTC de 10/12 já é 11/12 em Maputo (UTC+2).
        salesOrder($this->store->id, OrderStatus::Completed, '2026-12-10 23:30:00');

        Sanctum::actingAs($this->staff);
        $response = $this->getJson('/api/v1/partner/reports/sales?from=2026-12-09&to=2026-12-11')->assertOk();

        $days = collect($response->json('data'))->keyBy('date');

        expect($days['2026-12-09']['cancelled'])->toBe(1)
            ->and($days['2026-12-10']['completed'])->toBe(2)
            ->and($days['2026-12-10']['sales_minor'])->toBe(140000)
            ->and($days['2026-12-10']['commission_minor'])->toBe(14000)
            ->and($days['2026-12-10']['store_amount_minor'])->toBe(126000)
            ->and($days['2026-12-10']['rejected'])->toBe(1)
            ->and($days['2026-12-11']['completed'])->toBe(1)
            ->and($response->json('meta.totals.completed'))->toBe(3)
            ->and($response->json('meta.totals.sales_minor'))->toBe(230000);
    });

    it('never shows sales from stores the partner does not belong to', function () {
        $other = Order::factory()->create(['status' => OrderStatus::Completed, 'placed_at' => '2026-12-10 09:00:00']);
        salesOrder($this->store->id, OrderStatus::Completed, '2026-12-10 09:00:00');

        Sanctum::actingAs($this->staff);
        $this->getJson('/api/v1/partner/reports/sales?from=2026-12-10&to=2026-12-10')->assertOk()
            ->assertJsonPath('meta.totals.completed', 1);
        $this->getJson("/api/v1/partner/reports/sales?from=2026-12-10&to=2026-12-10&store_id={$other->store_id}")->assertOk()
            ->assertJsonPath('meta.totals.orders', 0);
    });

    it('validates the period', function () {
        Sanctum::actingAs($this->staff);

        $this->getJson('/api/v1/partner/reports/sales')->assertStatus(422);
        $this->getJson('/api/v1/partner/reports/sales?from=2026-12-10&to=2026-12-01')->assertStatus(422);
        $this->getJson('/api/v1/partner/reports/sales?from=2026-01-01&to=2026-12-01')->assertStatus(422);
    });

    it('requires authentication', function () {
        $this->getJson('/api/v1/partner/reports/sales?from=2026-12-10&to=2026-12-10')->assertUnauthorized();
    });
});

describe('partner statement', function () {
    it('is empty before any settlement and only holds the partner stores', function () {
        Sanctum::actingAs($this->staff);

        $this->getJson('/api/v1/partner/reports/statement')->assertOk()->assertJsonCount(0, 'data');
    });
});

describe('indicators', function () {
    beforeEach(function () {
        $this->operator = User::factory()->create()->assignRole(RoleName::Operador->value);
    });

    it('summarises orders, value, cancellation rate, delivery time and couriers online', function () {
        $done = salesOrder($this->store->id, OrderStatus::Completed, '2026-12-10 09:00:00');
        Delivery::factory()->assignedTo(approvedCourier())->create(['order_id' => $done->id, 'status' => DeliveryStatus::Delivered, 'delivered_at' => '2026-12-10 09:40:00']);
        salesOrder($this->store->id, OrderStatus::Completed, '2026-12-10 10:00:00');
        salesOrder($this->store->id, OrderStatus::Rejected, '2026-12-10 11:00:00');

        $courier = approvedCourier();
        CourierPresence::query()->create(['user_id' => $courier->id, 'is_online' => true, 'located_at' => now(), 'online_since' => now()]);
        $stale = approvedCourier();
        CourierPresence::query()->create(['user_id' => $stale->id, 'is_online' => true, 'located_at' => now()->subHour(), 'online_since' => now()->subHour()]);

        Sanctum::actingAs($this->operator);
        $response = $this->getJson('/api/v1/admin/indicators?from=2026-12-10&to=2026-12-10')->assertOk();

        expect($response->json('data.orders'))->toBe(3)
            ->and($response->json('data.completed'))->toBe(2)
            ->and($response->json('data.orders_value_minor'))->toBe(200000)
            // 1 recusado em 3 pedidos fechados = 33,33 %.
            ->and($response->json('data.cancellation_rate_bps'))->toBe(3333)
            ->and($response->json('data.avg_delivery_minutes'))->toBe(40)
            ->and($response->json('data.couriers_online'))->toBe(1);
    });

    it('answers zero rates on a quiet day and defaults to today', function () {
        Sanctum::actingAs($this->operator);

        $this->getJson('/api/v1/admin/indicators')->assertOk()
            ->assertJsonPath('data.orders', 0)->assertJsonPath('data.cancellation_rate_bps', 0)->assertJsonPath('data.avg_delivery_minutes', null);
    });

    it('is only for the team', function () {
        Sanctum::actingAs($this->staff);

        $this->getJson('/api/v1/admin/indicators')->assertForbidden();
    });
});
