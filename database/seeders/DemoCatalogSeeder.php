<?php

namespace Database\Seeders;

use App\Enums\PartnerStatus;
use App\Models\Category;
use App\Models\City;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCategory;
use App\Models\StoreHour;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Cinco lojas fictícias da Beira para desenvolver e demonstrar a app.
 *
 * Só corre em local e staging: nunca em produção. Nomes, moradas e preços são
 * inventados. Idempotente: pode correr mais vezes sem duplicar nada.
 */
class DemoCatalogSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Os dados de demonstração nunca correm em produção.');
        }

        $this->call([CitySeeder::class, CategorySeeder::class]);

        $city = City::query()->where('slug', 'beira')->firstOrFail();

        foreach ($this->stores() as $data) {
            $partner = Partner::query()->firstOrCreate(
                ['name' => $data['partner']],
                ['status' => PartnerStatus::Active->value],
            );

            $store = Store::query()->firstOrCreate(
                ['slug' => $data['slug']],
                [
                    'partner_id' => $partner->id,
                    'city_id' => $city->id,
                    'name' => $data['name'],
                    'description' => $data['description'],
                    'address_line' => $data['address'],
                    'latitude' => $data['lat'],
                    'longitude' => $data['lng'],
                    'phone' => $data['phone'],
                    'is_published' => true,
                ],
            );

            if (! $store->wasRecentlyCreated) {
                continue;
            }

            $category = Category::query()->where('slug', $data['category'])->first();
            if ($category !== null) {
                $store->categories()->syncWithoutDetaching([$category->id]);
            }

            foreach (range(1, 7) as $day) {
                StoreHour::query()->create([
                    'store_id' => $store->id,
                    'day_of_week' => $day,
                    'opens_at' => $data['opens'],
                    'closes_at' => $data['closes'],
                ]);
            }

            foreach ($data['menu'] as $order => $section) {
                $menuSection = StoreCategory::query()->create([
                    'store_id' => $store->id,
                    'name' => $section['name'],
                    'sort_order' => $order + 1,
                ]);

                foreach ($section['products'] as $position => $item) {
                    $product = Product::query()->create([
                        'store_id' => $store->id,
                        'store_category_id' => $menuSection->id,
                        'name' => $item['name'],
                        'description' => $item['description'] ?? null,
                        'price_minor' => $item['price'] * 100,
                        'sort_order' => $position + 1,
                        'is_available' => $item['available'] ?? true,
                    ]);

                    foreach ($item['options'] ?? [] as $groupOrder => $group) {
                        $optionGroup = OptionGroup::query()->create([
                            'product_id' => $product->id,
                            'name' => $group['name'],
                            'min_select' => $group['min'],
                            'max_select' => $group['max'],
                            'sort_order' => $groupOrder + 1,
                        ]);

                        foreach ($group['choices'] as $choiceOrder => [$name, $extra]) {
                            Option::query()->create([
                                'option_group_id' => $optionGroup->id,
                                'name' => $name,
                                'price_delta_minor' => $extra * 100,
                                'sort_order' => $choiceOrder + 1,
                            ]);
                        }
                    }
                }
            }
        }
    }

    /**
     * Preços em meticais inteiros (convertidos para centavos ao gravar).
     *
     * @return list<array<string, mixed>>
     */
    private function stores(): array
    {
        return [
            [
                'partner' => 'Demo Sabores Lda', 'slug' => 'demo-sabores-do-chaimite', 'name' => 'Sabores do Chaimite',
                'description' => 'Cozinha moçambicana caseira (loja fictícia).', 'address' => 'Rua Correia de Brito, Beira',
                'lat' => -19.8330, 'lng' => 34.8420, 'phone' => '+258840000101', 'category' => 'restaurantes',
                'opens' => '10:00:00', 'closes' => '22:00:00',
                'menu' => [
                    ['name' => 'Pratos', 'products' => [
                        ['name' => 'Frango grelhado', 'description' => 'Com molho piri-piri.', 'price' => 350, 'options' => [
                            ['name' => 'Acompanhamento', 'min' => 1, 'max' => 1, 'choices' => [['Arroz', 0], ['Batata frita', 50], ['Xima', 0]]],
                            ['name' => 'Extras', 'min' => 0, 'max' => 2, 'choices' => [['Molho extra', 20], ['Salada', 40]]],
                        ]],
                        ['name' => 'Matapa com camarão', 'price' => 420],
                        ['name' => 'Peixe do dia', 'price' => 480, 'available' => false],
                    ]],
                    ['name' => 'Bebidas', 'products' => [
                        ['name' => 'Sumo de manga', 'price' => 80],
                        ['name' => 'Refrigerante', 'price' => 60],
                    ]],
                ],
            ],
            [
                'partner' => 'Demo Padaria Lda', 'slug' => 'demo-padaria-macuti', 'name' => 'Padaria Macúti',
                'description' => 'Pão fresco e pastelaria (loja fictícia).', 'address' => 'Avenida Marginal, Macúti, Beira',
                'lat' => -19.8260, 'lng' => 34.8650, 'phone' => '+258840000102', 'category' => 'padaria',
                'opens' => '06:00:00', 'closes' => '19:00:00',
                'menu' => [
                    ['name' => 'Pão', 'products' => [
                        ['name' => 'Pão de trigo (6 unidades)', 'price' => 60],
                        ['name' => 'Pão de forma', 'price' => 110],
                    ]],
                    ['name' => 'Pastelaria', 'products' => [
                        ['name' => 'Bolo de coco (fatia)', 'price' => 70],
                        ['name' => 'Pastel de nata', 'price' => 55],
                    ]],
                ],
            ],
            [
                'partner' => 'Demo Farmácia Lda', 'slug' => 'demo-farmacia-ponta-gea', 'name' => 'Farmácia Ponta-Gêa',
                'description' => 'Higiene e cuidados do dia a dia (loja fictícia).', 'address' => 'Rua do Pungué, Ponta-Gêa, Beira',
                'lat' => -19.8390, 'lng' => 34.8530, 'phone' => '+258840000103', 'category' => 'farmacia',
                'opens' => '08:00:00', 'closes' => '20:00:00',
                'menu' => [
                    ['name' => 'Higiene', 'products' => [
                        ['name' => 'Sabonete (3 unidades)', 'price' => 90],
                        ['name' => 'Pasta de dentes', 'price' => 85],
                        ['name' => 'Protector solar', 'price' => 540],
                    ]],
                ],
            ],
            [
                'partner' => 'Demo Mercearia Lda', 'slug' => 'demo-mercearia-munhava', 'name' => 'Mercearia Munhava',
                'description' => 'Produtos básicos para a casa (loja fictícia).', 'address' => 'Bairro da Munhava, Beira',
                'lat' => -19.7960, 'lng' => 34.8700, 'phone' => '+258840000104', 'category' => 'mercearia',
                'opens' => '07:00:00', 'closes' => '21:00:00',
                'menu' => [
                    ['name' => 'Básicos', 'products' => [
                        ['name' => 'Arroz (2 kg)', 'price' => 190],
                        ['name' => 'Óleo alimentar (1 L)', 'price' => 160],
                        ['name' => 'Açúcar (1 kg)', 'price' => 85],
                    ]],
                ],
            ],
            [
                'partner' => 'Demo Bebidas Lda', 'slug' => 'demo-bebidas-do-povo', 'name' => 'Bebidas do Povo',
                'description' => 'Sumos, águas e refrigerantes (loja fictícia).', 'address' => 'Avenida Eduardo Mondlane, Beira',
                'lat' => -19.8450, 'lng' => 34.8380, 'phone' => '+258840000105', 'category' => 'bebidas',
                'opens' => '09:00:00', 'closes' => '02:00:00',
                'menu' => [
                    ['name' => 'Bebidas', 'products' => [
                        ['name' => 'Água (1,5 L)', 'price' => 35],
                        ['name' => 'Sumo de laranja (1 L)', 'price' => 95],
                    ]],
                ],
            ],
        ];
    }
}
