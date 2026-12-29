<?php

use App\Models\AuditLog;
use App\Models\ServiceZone;
use App\Models\Store;
use App\Services\Delivery\ServiceAreaChecker;
use Database\Seeders\CitySeeder;

it('creates the initial Beira zone, active and covering the city', function () {
    $this->seed(CitySeeder::class);

    $this->artisan('zone:create-beira')->assertExitCode(0);

    $zone = ServiceZone::query()->firstOrFail();
    $store = Store::factory()->create(['city_id' => $zone->city_id, 'latitude' => -19.84, 'longitude' => 34.84]);
    $area = new ServiceAreaChecker;

    expect($zone->is_active)->toBeTrue()
        ->and($area->check($store, -19.8436, 34.8389))->toBe('ok')   // centro
        ->and($area->check($store, -19.7964, 34.9076))->toBe('ok')   // aeroporto
        ->and($area->check($store, -19.6100, 34.7400))->toBe('outside_zone') // Dondo
        ->and(AuditLog::query()->where('action', 'service_zone.created')->count())->toBe(1);
});

it('does nothing when the city already has zones', function () {
    $this->seed(CitySeeder::class);

    $this->artisan('zone:create-beira')->assertExitCode(0);
    $this->artisan('zone:create-beira')->assertExitCode(0);

    expect(ServiceZone::query()->count())->toBe(1);
});

it('fails with a clear message when the city does not exist', function () {
    $this->artisan('zone:create-beira')->assertExitCode(1);

    expect(ServiceZone::query()->count())->toBe(0);
});
