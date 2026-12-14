<?php

use App\Enums\DeliveryStatus;
use App\Enums\OfferStatus;
use App\Enums\RoleName;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

function onlineCourier(float $lat = -19.84, float $lng = 34.85): User
{
    $courier = approvedCourier();
    CourierPresence::query()->create([
        'user_id' => $courier->id, 'is_online' => true, 'latitude' => $lat, 'longitude' => $lng,
        'located_at' => now(), 'online_since' => now(),
    ]);

    return $courier;
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->operator = User::factory()->create()->assignRole(RoleName::Operador->value);
    Sanctum::actingAs($this->operator);
});

it('lists unassigned deliveries with store, destination and waiting time', function () {
    $store = Store::factory()->create(['latitude' => -19.83, 'longitude' => 34.84]);
    $order = Order::factory()->create(['store_id' => $store->id]);
    $delivery = Delivery::factory()->create(['order_id' => $order->id]);
    Delivery::factory()->create(['status' => DeliveryStatus::Delivered, 'courier_id' => approvedCourier()->id]);

    $this->getJson('/api/v1/admin/deliveries')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $delivery->id)
        ->assertJsonPath('data.0.store.name', $store->name)
        ->assertJsonPath('data.0.order_number', $order->number)
        ->assertJsonStructure(['data' => [['destination' => ['neighborhood', 'reference_point'], 'waiting_minutes']]]);
});

it('lists only online couriers, nearest first, with free/busy', function () {
    $store = Store::factory()->create(['latitude' => -19.83, 'longitude' => 34.84]);
    $delivery = Delivery::factory()->create(['order_id' => Order::factory()->create(['store_id' => $store->id])->id]);

    $near = onlineCourier(-19.831, 34.841);
    $far = onlineCourier(-19.90, 34.90);
    approvedCourier(); // offline: nunca aparece
    Delivery::factory()->assignedTo($far)->create();

    $rows = $this->getJson('/api/v1/admin/couriers/online?delivery_id='.$delivery->id)->assertOk()->json('data');

    expect($rows)->toHaveCount(2)
        ->and($rows[0]['courier_id'])->toBe($near->id)
        ->and($rows[0]['free'])->toBeTrue()
        ->and($rows[0]['distance_to_store_m'])->toBeLessThan(500)
        ->and($rows[1]['courier_id'])->toBe($far->id)
        ->and($rows[1]['free'])->toBeFalse();
});

it('sends an offer that expires after the configured time', function () {
    config(['delivery.offer_ttl_seconds' => 45]);
    $courier = onlineCourier();
    $delivery = Delivery::factory()->create();

    $this->postJson("/api/v1/admin/deliveries/{$delivery->id}/offer", ['courier_id' => $courier->id])
        ->assertCreated()->assertJsonPath('data.status', 'pending');

    $offer = DeliveryOffer::query()->sole();
    expect($delivery->fresh()->status)->toBe(DeliveryStatus::Offered)
        ->and($offer->offered_by)->toBe($this->operator->id)
        ->and((int) now()->diffInSeconds($offer->expires_at, true))->toBeBetween(43, 46)
        ->and(App\Models\AuditLog::query()->where('action', 'delivery.offered')->exists())->toBeTrue();
});

it('refuses offers to offline, busy or unapproved couriers', function () {
    $delivery = Delivery::factory()->create();

    $offline = approvedCourier();
    $this->postJson("/api/v1/admin/deliveries/{$delivery->id}/offer", ['courier_id' => $offline->id])
        ->assertStatus(422)->assertJsonPath('error.code', 'courier_not_available');

    $busy = onlineCourier();
    Delivery::factory()->assignedTo($busy)->create();
    $this->postJson("/api/v1/admin/deliveries/{$delivery->id}/offer", ['courier_id' => $busy->id])->assertStatus(422);

    $customer = User::factory()->create();
    $this->postJson("/api/v1/admin/deliveries/{$delivery->id}/offer", ['courier_id' => $customer->id])->assertStatus(422);

    expect(DeliveryOffer::query()->count())->toBe(0)
        ->and($delivery->fresh()->status)->toBe(DeliveryStatus::Unassigned);
});

it('does not offer the same delivery twice, nor give two offers to one courier', function () {
    $courier = onlineCourier();
    $other = onlineCourier();
    $first = Delivery::factory()->create();
    $second = Delivery::factory()->create();

    $this->postJson("/api/v1/admin/deliveries/{$first->id}/offer", ['courier_id' => $courier->id])->assertCreated();
    $this->postJson("/api/v1/admin/deliveries/{$first->id}/offer", ['courier_id' => $other->id])
        ->assertStatus(409)->assertJsonPath('error.code', 'delivery_not_unassigned');
    $this->postJson("/api/v1/admin/deliveries/{$second->id}/offer", ['courier_id' => $courier->id])->assertStatus(422);

    expect(DeliveryOffer::query()->where('status', OfferStatus::Pending->value)->count())->toBe(1);
});

it('is only for people with the dispatch permission', function () {
    foreach ([User::factory()->create(), approvedCourier(), User::factory()->create()->assignRole(RoleName::Parceiro->value)] as $user) {
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/admin/deliveries')->assertForbidden();
        $this->getJson('/api/v1/admin/couriers/online')->assertForbidden();
        $this->postJson('/api/v1/admin/deliveries/1/offer', ['courier_id' => 1])->assertForbidden();
    }

    Sanctum::actingAs(User::factory()->create()->assignRole(RoleName::Admin->value));
    $this->getJson('/api/v1/admin/deliveries')->assertOk();
});
