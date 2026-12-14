<?php

namespace Database\Seeders;

use App\Models\User;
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
            $this->call(DemoCatalogSeeder::class);

            User::query()->firstOrCreate(
                ['phone' => '+258840000001'],
                ['name' => 'Cliente de Teste', 'password' => 'password', 'phone_verified_at' => now()],
            );
        }
    }
}
