<?php

use App\Models\City;
use App\Models\ServiceZone;
use App\Models\Store;
use App\Services\Delivery\ServiceAreaChecker;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->city = City::factory()->create();
    $this->zone = ServiceZone::factory()->create(['city_id' => $this->city->id]);
    $this->checker = new ServiceAreaChecker;
});

function storeAt(City $city, ?int $radius = null, float $lat = -19.83, float $lng = 34.85): Store
{
    return Store::factory()->create([
        'city_id' => $city->id, 'latitude' => $lat, 'longitude' => $lng, 'max_delivery_radius_m' => $radius,
    ]);
}

it('covers points inside an active zone', function () {
    expect($this->checker->check(storeAt($this->city), -19.84, 34.86))->toBe('ok');
});

it('refuses points outside every zone', function () {
    expect($this->checker->check(storeAt($this->city), -19.95, 34.86))->toBe('outside_zone');
});

it('ignores inactive zones', function () {
    $this->zone->update(['is_active' => false]);

    expect($this->checker->check(storeAt($this->city), -19.84, 34.86))->toBe('outside_zone');
});

it('ignores zones of other cities', function () {
    $other = City::factory()->create();

    expect($this->checker->check(storeAt($other), -19.84, 34.86))->toBe('outside_zone');
});

it('accepts a point on the zone border', function () {
    expect($this->checker->check(storeAt($this->city), -19.83, 34.80))->toBe('ok');
});

it('applies the store radius, inclusive, on top of the zone', function () {
    $store = storeAt($this->city, radius: 1200);

    // 0,01° de latitude ≈ 1 112 m: dentro do raio.
    expect($this->checker->check($store, -19.84, 34.85))->toBe('ok');
    // 0,02° ≈ 2 224 m: fora do raio mas dentro da zona.
    expect($this->checker->check($store, -19.85, 34.85))->toBe('outside_radius');

    $store->update(['max_delivery_radius_m' => 2300]);
    expect($this->checker->check($store->refresh(), -19.85, 34.85))->toBe('ok');
});

it('has no radius limit when the store has none', function () {
    expect($this->checker->covers(storeAt($this->city), -19.87, 34.89))->toBeTrue();
});

it('cannot measure a radius for a store without coordinates', function () {
    $store = Store::factory()->create([
        'city_id' => $this->city->id, 'latitude' => null, 'longitude' => null, 'max_delivery_radius_m' => 3000,
    ]);

    expect($this->checker->check($store, -19.84, 34.86))->toBe('store_without_location');
});

it('refuses a radius that makes no sense', function (int $radius) {
    expect(fn () => DB::transaction(fn () => storeAt($this->city, $radius)))->toThrow(QueryException::class);
})->with([0, 100001]);
