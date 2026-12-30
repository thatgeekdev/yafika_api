<?php

use App\Enums\RoleName;
use App\Models\CourierLocation;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\User;
use App\Services\Delivery\CourierPresenceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->courier = approvedCourier();
    Sanctum::actingAs($this->courier);
});

it('starts offline and goes online and offline', function () {
    $this->getJson('/api/v1/courier/status')->assertOk()->assertJsonPath('data.online', false);

    $this->postJson('/api/v1/courier/status', ['online' => true])
        ->assertOk()->assertJsonPath('data.online', true)->assertJsonPath('data.has_active_delivery', false);

    expect(CourierPresence::query()->find($this->courier->id)->is_online)->toBeTrue();

    $this->postJson('/api/v1/courier/status', ['online' => false])->assertOk()->assertJsonPath('data.online', false);
});

it('accepts a location only while online', function () {
    $this->postJson('/api/v1/courier/location', ['latitude' => -19.84, 'longitude' => 34.85])
        ->assertStatus(409)->assertJsonPath('error.code', 'courier_offline');

    expect(CourierLocation::query()->count())->toBe(0);

    $this->postJson('/api/v1/courier/status', ['online' => true]);
    $this->postJson('/api/v1/courier/location', ['latitude' => -19.84, 'longitude' => 34.85])
        ->assertOk()->assertJsonPath('data.online', true);

    $presence = CourierPresence::query()->find($this->courier->id);
    expect((float) $presence->latitude)->toBe(-19.84)
        ->and($presence->located_at)->not->toBeNull()
        ->and(CourierLocation::query()->count())->toBe(1);
});

it('rejects positions outside Mozambique and malformed ones', function () {
    $this->postJson('/api/v1/courier/status', ['online' => true]);

    $this->postJson('/api/v1/courier/location', ['latitude' => 48.85, 'longitude' => 2.35])
        ->assertStatus(422)->assertJsonPath('error.code', 'invalid_location');
    $this->postJson('/api/v1/courier/location', ['latitude' => 'x'])->assertStatus(422);

    expect(CourierLocation::query()->count())->toBe(0);
});

it('ties the history point to the active delivery', function () {
    $delivery = Delivery::factory()->assignedTo($this->courier)->create();
    $this->postJson('/api/v1/courier/status', ['online' => true]);
    $this->postJson('/api/v1/courier/location', ['latitude' => -19.84, 'longitude' => 34.85])->assertOk();

    expect(CourierLocation::query()->first()->delivery_id)->toBe($delivery->id);
});

it('does not let a courier go offline in the middle of a delivery', function () {
    Delivery::factory()->assignedTo($this->courier)->create();
    $this->postJson('/api/v1/courier/status', ['online' => true]);

    $this->postJson('/api/v1/courier/status', ['online' => false])
        ->assertStatus(409)->assertJsonPath('error.code', 'delivery_in_progress');

    expect(CourierPresence::query()->find($this->courier->id)->is_online)->toBeTrue();
});

it('is only for approved couriers', function () {
    $customer = User::factory()->create();
    Sanctum::actingAs($customer);

    $this->postJson('/api/v1/courier/status', ['online' => true])
        ->assertForbidden()->assertJsonPath('error.code', 'courier_not_approved');

    $pending = User::factory()->create()->assignRole(RoleName::Entregador->value);
    Sanctum::actingAs($pending);
    $this->getJson('/api/v1/courier/status')->assertForbidden();
});

it('limits location updates per minute', function () {
    $this->postJson('/api/v1/courier/status', ['online' => true]);

    foreach (range(1, 12) as $i) {
        $this->postJson('/api/v1/courier/location', ['latitude' => -19.84, 'longitude' => 34.85])->assertOk();
    }

    $this->postJson('/api/v1/courier/location', ['latitude' => -19.84, 'longitude' => 34.85])->assertStatus(429);
});

it('deletes positions older than the retention and keeps recent ones', function () {
    config(['delivery.location_retention_days' => 30]);
    $user = $this->courier;

    CourierLocation::query()->create(['user_id' => $user->id, 'latitude' => -19.8, 'longitude' => 34.8, 'recorded_at' => now()->subDays(31)]);
    CourierLocation::query()->create(['user_id' => $user->id, 'latitude' => -19.8, 'longitude' => 34.8, 'recorded_at' => now()->subDays(29)]);

    expect(app(CourierPresenceService::class)->pruneLocations())->toBe(1)
        ->and(CourierLocation::query()->count())->toBe(1);

    $this->artisan('couriers:prune-locations')->assertSuccessful();
});
