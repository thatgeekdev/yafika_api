<?php

use App\Models\City;
use Database\Seeders\CitySeeder;

it('seeds Beira as the only active city', function () {
    $this->seed(CitySeeder::class);

    $beira = City::query()->where('slug', 'beira')->firstOrFail();

    expect($beira->name)->toBe('Beira')
        ->and($beira->is_active)->toBeTrue()
        ->and($beira->currency)->toBe('MZN')
        ->and($beira->timezone)->toBe('Africa/Maputo')
        ->and(City::query()->active()->count())->toBe(1);
});

it('can run more than once without duplicating cities', function () {
    $this->seed(CitySeeder::class);
    $this->seed(CitySeeder::class);

    expect(City::query()->count())->toBe(1);
});
