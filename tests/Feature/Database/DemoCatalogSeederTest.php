<?php

use App\Models\Option;
use App\Models\Product;
use App\Models\Store;
use App\Services\Stores\StoreAvailability;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoCatalogSeeder;

it('creates five fictional stores in Beira that the public API shows', function () {
    $this->seed(DemoCatalogSeeder::class);

    expect(Store::query()->visible()->count())->toBe(5);

    $response = $this->getJson('/api/v1/stores')->assertOk()->assertJsonCount(5, 'data');
    $firstId = $response->json('data.0.id');

    $this->getJson("/api/v1/stores/{$firstId}/menu")->assertOk();
});

it('can run more than once without duplicating anything', function () {
    $this->seed(DemoCatalogSeeder::class);
    $stores = Store::query()->count();
    $products = Product::query()->count();
    $options = Option::query()->count();

    $this->seed(DemoCatalogSeeder::class);

    expect(Store::query()->count())->toBe($stores)
        ->and(Product::query()->count())->toBe($products)
        ->and(Option::query()->count())->toBe($options);
});

it('stores every price in whole centavos and has at least one sold out product and one required option group', function () {
    $this->seed(DemoCatalogSeeder::class);

    expect(Product::query()->where('price_minor', '<=', 0)->count())->toBe(0)
        ->and(Product::query()->where('is_available', false)->count())->toBeGreaterThan(0)
        ->and(App\Models\OptionGroup::query()->where('min_select', '>=', 1)->count())->toBeGreaterThan(0);
});

it('has a store that closes after midnight and is open at 01:00', function () {
    $this->seed(DemoCatalogSeeder::class);
    $store = Store::query()->where('slug', 'demo-bebidas-do-povo')->firstOrFail();

    $open = app(StoreAvailability::class)->isOpenAt($store, CarbonImmutable::parse('2026-12-15 01:00', 'Africa/Maputo'));

    expect($open)->toBeTrue();
});

it('never runs in production', function () {
    $this->app['env'] = 'production';

    // Directamente: o comando db:seed recusa-se a correr em produção antes de chegar ao seeder.
    expect(fn () => (new DemoCatalogSeeder)->setContainer($this->app)->run())->toThrow(RuntimeException::class);
    expect(Store::query()->count())->toBe(0);
});

it('is part of the default seeding only in local and staging', function () {
    $this->app['env'] = 'testing';
    (new DatabaseSeeder)->setContainer($this->app)->run();
    expect(Store::query()->count())->toBe(0);

    $this->app['env'] = 'local';
    (new DatabaseSeeder)->setContainer($this->app)->run();
    expect(Store::query()->count())->toBe(5);
});
