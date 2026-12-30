<?php

namespace Database\Seeders;

use App\Models\City;
use Illuminate\Database\Seeder;

/**
 * Reference data required in every environment, production included.
 * Safe to run more than once: it updates instead of duplicating.
 */
class CitySeeder extends Seeder
{
    public function run(): void
    {
        City::query()->updateOrCreate(
            ['slug' => 'beira'],
            [
                'name' => 'Beira',
                'country_code' => 'MZ',
                'timezone' => 'Africa/Maputo',
                'currency' => 'MZN',
                'is_active' => true,
            ],
        );
    }
}
