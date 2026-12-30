<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Reference data runs everywhere; demo accounts only outside production.
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            CitySeeder::class,
            CategorySeeder::class,
        ]);

        if (app()->environment('local', 'staging')) {
            // Catálogo, zona, tarifa e todas as contas de teste (ver DemoUsersSeeder).
            $this->call(DemoOperationsSeeder::class);
        }
    }
}
