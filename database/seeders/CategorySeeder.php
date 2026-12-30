<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

/**
 * Categorias globais de partida. Idempotente: não repõe nome, ordem nem
 * estado de uma categoria que a administração já tenha mudado.
 */
class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['slug' => 'restaurantes', 'name' => 'Restaurantes'],
            ['slug' => 'mercearia', 'name' => 'Mercearia'],
            ['slug' => 'farmacia', 'name' => 'Farmácia'],
            ['slug' => 'padaria', 'name' => 'Padaria e pastelaria'],
            ['slug' => 'bebidas', 'name' => 'Bebidas'],
        ];

        foreach ($categories as $order => $category) {
            Category::query()->firstOrCreate(
                ['slug' => $category['slug']],
                ['name' => $category['name'], 'sort_order' => $order + 1, 'is_active' => true],
            );
        }
    }
}
