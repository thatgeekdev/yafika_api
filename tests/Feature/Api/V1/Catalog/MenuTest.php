<?php

use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCategory;

it('returns the menu by section, with products and options', function () {
    $store = Store::factory()->create();
    $dishes = StoreCategory::factory()->create(['store_id' => $store->id, 'name' => 'Pratos', 'sort_order' => 1]);
    $drinks = StoreCategory::factory()->create(['store_id' => $store->id, 'name' => 'Bebidas', 'sort_order' => 2]);

    $chicken = Product::factory()->create([
        'store_id' => $store->id, 'store_category_id' => $dishes->id,
        'name' => 'Frango grelhado', 'price_minor' => 35000, 'image_path' => 'products/frango.jpg',
    ]);
    $group = OptionGroup::factory()->required()->create(['product_id' => $chicken->id, 'name' => 'Acompanhamento']);
    Option::factory()->create(['option_group_id' => $group->id, 'name' => 'Arroz', 'price_delta_minor' => 0]);
    Option::factory()->create(['option_group_id' => $group->id, 'name' => 'Batata frita', 'price_delta_minor' => 5000, 'sort_order' => 1]);
    Product::factory()->create(['store_id' => $store->id, 'store_category_id' => $drinks->id, 'name' => 'Sumo de manga']);

    $this->getJson("/api/v1/stores/{$store->id}/menu")
        ->assertOk()
        ->assertJsonPath('data.store_id', $store->id)
        ->assertJsonCount(2, 'data.sections')
        ->assertJsonPath('data.sections.0.name', 'Pratos')
        ->assertJsonPath('data.sections.0.products.0.name', 'Frango grelhado')
        ->assertJsonPath('data.sections.0.products.0.price_minor', 35000)
        ->assertJsonPath('data.sections.0.products.0.currency', 'MZN')
        ->assertJsonPath('data.sections.0.products.0.option_groups.0.name', 'Acompanhamento')
        ->assertJsonPath('data.sections.0.products.0.option_groups.0.required', true)
        ->assertJsonPath('data.sections.0.products.0.option_groups.0.options.1.price_delta_minor', 5000)
        ->assertJsonPath('data.sections.1.name', 'Bebidas');
});

it('keeps sold out products in the menu marked as unavailable, and hides deleted ones', function () {
    $store = Store::factory()->create();
    Product::factory()->create(['store_id' => $store->id, 'name' => 'Disponível']);
    Product::factory()->soldOut()->create(['store_id' => $store->id, 'name' => 'Esgotado']);
    Product::factory()->create(['store_id' => $store->id, 'name' => 'Apagado'])->delete();

    $response = $this->getJson("/api/v1/stores/{$store->id}/menu")->assertOk();

    $products = collect($response->json('data.sections.0.products'))->pluck('is_available', 'name')->all();
    expect($products)->toBe(['Disponível' => true, 'Esgotado' => false]);
});

it('puts products without a section first and skips empty sections', function () {
    $store = Store::factory()->create();
    $section = StoreCategory::factory()->create(['store_id' => $store->id, 'name' => 'Com produtos']);
    StoreCategory::factory()->create(['store_id' => $store->id, 'name' => 'Vazia']);
    Product::factory()->create(['store_id' => $store->id, 'name' => 'Solto']);
    Product::factory()->create(['store_id' => $store->id, 'store_category_id' => $section->id, 'name' => 'Arrumado']);

    $response = $this->getJson("/api/v1/stores/{$store->id}/menu")->assertOk();

    expect($response->json('data.sections.*.name'))->toBe([null, 'Com produtos'])
        ->and($response->json('data.sections.0.products.0.name'))->toBe('Solto');
});

it('never mixes the products of another store into a menu', function () {
    $mine = Store::factory()->create();
    $other = Store::factory()->create();
    Product::factory()->create(['store_id' => $mine->id, 'name' => 'Meu']);
    Product::factory()->create(['store_id' => $other->id, 'name' => 'Do vizinho']);

    $names = $this->getJson("/api/v1/stores/{$mine->id}/menu")->assertOk()->json('data.sections.*.products.*.name');

    expect($names)->toBe(['Meu']);
});

it('returns an empty menu for a store with no products', function () {
    $store = Store::factory()->create();

    $this->getJson("/api/v1/stores/{$store->id}/menu")
        ->assertOk()
        ->assertJsonPath('data.sections', []);
});

it('does not run a query per product when building a big menu', function () {
    $store = Store::factory()->create();
    Product::factory()->count(15)->create(['store_id' => $store->id])->each(function (Product $product) {
        $group = OptionGroup::factory()->create(['product_id' => $product->id]);
        Option::factory()->count(2)->create(['option_group_id' => $group->id]);
    });

    $count = 0;
    DB::listen(function () use (&$count) {
        $count++;
    });

    $this->getJson("/api/v1/stores/{$store->id}/menu")->assertOk();

    expect($count)->toBeLessThan(10);
});
