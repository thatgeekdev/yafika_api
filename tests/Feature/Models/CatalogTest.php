<?php

use App\Models\Category;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCategory;
use Database\Seeders\CategorySeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function refuses(Closure $callback): void
{
    expect(fn () => DB::transaction($callback))->toThrow(QueryException::class);
}

it('builds a menu: sections, products, option groups and options', function () {
    $store = Store::factory()->create();
    $section = StoreCategory::factory()->create(['store_id' => $store->id, 'name' => 'Pratos do dia']);
    $product = Product::factory()->create([
        'store_id' => $store->id,
        'store_category_id' => $section->id,
        'name' => 'Frango grelhado',
        'price_minor' => 35000,
    ]);
    $group = OptionGroup::factory()->required()->create(['product_id' => $product->id, 'name' => 'Acompanhamento']);
    Option::factory()->create(['option_group_id' => $group->id, 'name' => 'Arroz']);
    Option::factory()->create(['option_group_id' => $group->id, 'name' => 'Batata frita', 'price_delta_minor' => 5000]);

    $product = $product->fresh(['optionGroups.options', 'storeCategory']);

    expect($product->price_minor)->toBe(35000)
        ->and($product->currency)->toBe('MZN')
        ->and($product->storeCategory->name)->toBe('Pratos do dia')
        ->and($product->optionGroups)->toHaveCount(1)
        ->and($product->optionGroups[0]->isRequired())->toBeTrue()
        ->and($product->optionGroups[0]->options->pluck('price_delta_minor')->all())->toBe([0, 5000])
        ->and($store->menuSections)->toHaveCount(1);
});

it('never accepts a negative price or a price with decimals as a float', function () {
    $store = Store::factory()->create();

    refuses(fn () => Product::factory()->create(['store_id' => $store->id, 'price_minor' => -1]));

    $product = Product::factory()->create(['store_id' => $store->id, 'price_minor' => 0]);
    expect($product->fresh()->price_minor)->toBe(0)->toBeInt();
});

it('refuses a badly formed currency code', function () {
    refuses(fn () => Product::factory()->create(['currency' => 'mzn']));
    refuses(fn () => Product::factory()->create(['currency' => 'MZ']));
});

it('refuses a negative option surcharge', function () {
    refuses(fn () => Option::factory()->create(['price_delta_minor' => -500]));
});

it('refuses an option group whose minimum is above its maximum', function () {
    refuses(fn () => OptionGroup::factory()->create(['min_select' => 3, 'max_select' => 2]));
    refuses(fn () => OptionGroup::factory()->create(['min_select' => 0, 'max_select' => 0]));
});

it('always keeps a product inside one store: its section must belong to the same store', function () {
    $storeA = Store::factory()->create();
    $storeB = Store::factory()->create();
    $sectionOfB = StoreCategory::factory()->create(['store_id' => $storeB->id]);

    refuses(fn () => Product::factory()->create([
        'store_id' => $storeA->id,
        'store_category_id' => $sectionOfB->id,
    ]));

    // Sem secção, ou com uma secção da própria loja, é válido.
    expect(Product::factory()->create(['store_id' => $storeA->id])->store_category_id)->toBeNull();
    $sectionOfA = StoreCategory::factory()->create(['store_id' => $storeA->id]);
    expect(Product::factory()->create(['store_id' => $storeA->id, 'store_category_id' => $sectionOfA->id])->store_category_id)
        ->toBe($sectionOfA->id);
});

it('keeps the products of a deleted section, now without a section', function () {
    $store = Store::factory()->create();
    $section = StoreCategory::factory()->create(['store_id' => $store->id]);
    $product = Product::factory()->create(['store_id' => $store->id, 'store_category_id' => $section->id]);

    $section->delete();

    $product->refresh();
    expect($product->store_category_id)->toBeNull()
        ->and($product->store_id)->toBe($store->id);
});

it('soft deletes products so past orders can still refer to them', function () {
    $product = Product::factory()->create();

    $product->delete();

    expect(Product::query()->count())->toBe(0)
        ->and(Product::withTrashed()->count())->toBe(1);
});

it('does not delete a store that still has products', function () {
    $product = Product::factory()->create();

    refuses(fn () => $product->store->delete());
});

it('removes the options when their group or product is removed for good', function () {
    $option = Option::factory()->create();

    $option->group->delete();

    expect(Option::query()->count())->toBe(0);
});

it('links a store to several global categories', function () {
    $store = Store::factory()->create();
    $restaurants = Category::factory()->create(['name' => 'Restaurantes', 'slug' => 'restaurantes', 'sort_order' => 1]);
    $drinks = Category::factory()->create(['name' => 'Bebidas', 'slug' => 'bebidas', 'sort_order' => 2]);

    $store->categories()->attach([$restaurants->id, $drinks->id]);

    expect($store->fresh()->categories->pluck('slug')->all())->toBe(['restaurantes', 'bebidas']);

    refuses(fn () => $store->categories()->attach($restaurants->id)); // a mesma duas vezes
});

it('seeds the global categories once and never overwrites admin changes', function () {
    $this->seed(CategorySeeder::class);
    Category::query()->where('slug', 'bebidas')->update(['name' => 'Bebidas e sumos', 'is_active' => false]);

    $this->seed(CategorySeeder::class);

    expect(Category::query()->count())->toBe(5)
        ->and(Category::query()->where('slug', 'bebidas')->first()->name)->toBe('Bebidas e sumos')
        ->and(Category::query()->active()->count())->toBe(4)
        ->and(Category::query()->orderBy('sort_order')->first()->slug)->toBe('restaurantes');
});
