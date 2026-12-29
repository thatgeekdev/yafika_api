<?php

use App\Enums\PartnerStatus;
use App\Enums\StoreMemberRole;
use App\Filament\Parceiro\Resources\MenuSections\Pages\ManageMenuSections;
use App\Filament\Parceiro\Resources\Products\Pages\CreateProduct;
use App\Filament\Parceiro\Resources\Products\Pages\EditProduct;
use App\Filament\Parceiro\Resources\Products\Pages\ListProducts;
use App\Filament\Parceiro\Resources\Products\RelationManagers\OptionGroupsRelationManager;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\OptionGroup;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCategory;
use App\Models\StoreMember;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->partner = Partner::factory()->create();
    $this->store = Store::factory()->create(['partner_id' => $this->partner->id, 'city_id' => City::factory()->active()->create()->id, 'is_published' => true]);
    $this->other = Store::factory()->create(['partner_id' => $this->partner->id, 'city_id' => $this->store->city_id, 'is_published' => true]);

    $this->owner = User::factory()->withEmail()->create();
    $this->staff = User::factory()->withEmail()->create();
    (new StoreMember)->forceFill(['store_id' => $this->store->id, 'user_id' => $this->owner->id, 'role' => StoreMemberRole::Owner->value])->save();
    (new StoreMember)->forceFill(['store_id' => $this->store->id, 'user_id' => $this->staff->id, 'role' => StoreMemberRole::Staff->value])->save();

    Filament::setCurrentPanel('parceiro');
});

function asUser(User $user)
{
    test()->actingAs($user);
    Filament::setTenant(test()->store);

    return Livewire::actingAs($user);
}

function productForm(array $override = []): array
{
    return array_merge([
        'name' => 'Frango grelhado',
        'price_minor' => '350,50',
        'description' => 'Com piri-piri.',
        'is_available' => true,
        'sort_order' => 1,
    ], $override);
}

describe('produtos', function () {
    it('o dono cria um produto em centavos, na sua loja, com auditoria', function () {
        $section = StoreCategory::factory()->create(['store_id' => $this->store->id]);

        asUser($this->owner)->test(CreateProduct::class)
            ->fillForm(productForm(['store_category_id' => $section->id]))
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::query()->firstOrFail();

        expect($product->price_minor)->toBe(35050)
            ->and($product->currency)->toBe('MZN')
            ->and($product->store_id)->toBe($this->store->id)
            ->and($product->store_category_id)->toBe($section->id)
            ->and(AuditLog::query()->where('action', 'product.created')->exists())->toBeTrue();
    });

    it('o funcionário também cria e edita', function () {
        asUser($this->staff)->test(CreateProduct::class)
            ->fillForm(productForm())
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::query()->firstOrFail();

        asUser($this->staff)->test(EditProduct::class, ['record' => $product->getKey()])
            ->assertFormSet(['price_minor' => '350,50'])
            ->fillForm(['price_minor' => '400'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($product->fresh()->price_minor)->toBe(40000)
            ->and(AuditLog::query()->where('action', 'product.updated')->exists())->toBeTrue();
    });

    it('recusa preços inválidos', function (string $price) {
        asUser($this->owner)->test(CreateProduct::class)
            ->fillForm(productForm(['price_minor' => $price]))
            ->call('create')
            ->assertHasFormErrors(['price_minor']);

        expect(Product::query()->count())->toBe(0);
    })->with(['abc', '0', '-5', '10,555', '99999999', '']);

    it('não deixa pôr o produto numa secção de outra loja', function () {
        $foreign = StoreCategory::factory()->create(['store_id' => $this->other->id]);

        asUser($this->owner)->test(CreateProduct::class)
            ->fillForm(productForm(['store_category_id' => $foreign->id]))
            ->call('create')
            ->assertHasFormErrors(['store_category_id']);
    });

    it('só mostra os produtos da loja activa', function () {
        $mine = Product::factory()->create(['store_id' => $this->store->id]);
        $theirs = Product::factory()->create(['store_id' => $this->other->id]);

        asUser($this->owner)->test(ListProducts::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs]);
    });

    it('não abre o produto de outra loja', function () {
        $theirs = Product::factory()->create(['store_id' => $this->other->id]);

        $this->actingAs($this->owner)
            ->get("/parceiro/{$this->store->slug}/products/{$theirs->id}/edit")
            ->assertNotFound();
    });

    it('um estranho não entra no catálogo', function () {
        $stranger = User::factory()->withEmail()->create();

        $this->actingAs($stranger)->get("/parceiro/{$this->store->slug}/products")->assertForbidden();
    });

    it('marcar esgotado tira o produto da compra na API', function () {
        $product = Product::factory()->create(['store_id' => $this->store->id, 'is_available' => true]);

        asUser($this->staff)->test(ListProducts::class)
            ->callTableAction('toggle', $product)
            ->assertNotified('Produto marcado como esgotado.');

        expect($product->fresh()->is_available)->toBeFalse()
            ->and(AuditLog::query()->where('action', 'product.availability_changed')->exists())->toBeTrue();

        $this->getJson("/api/v1/stores/{$this->store->id}/menu")->assertOk()->assertJsonFragment(['id' => $product->id, 'is_available' => false]);

        asUser($this->staff)->test(ListProducts::class)->callTableAction('toggle', $product);

        expect($product->fresh()->is_available)->toBeTrue();
    });

    it('só o dono apaga produtos (e o apagado deixa de aparecer)', function () {
        $product = Product::factory()->create(['store_id' => $this->store->id]);

        asUser($this->staff)->test(ListProducts::class)
            ->assertTableActionHidden('delete', $product);

        asUser($this->owner)->test(ListProducts::class)
            ->callTableAction('delete', $product);

        expect(Product::query()->whereKey($product->id)->exists())->toBeFalse()
            ->and(Product::withTrashed()->whereKey($product->id)->exists())->toBeTrue();
    });

    it('um parceiro suspenso deixa de poder criar', function () {
        $this->partner->update(['status' => PartnerStatus::Suspended->value]);

        $this->actingAs($this->owner)->get("/parceiro/{$this->store->slug}/products/create")->assertForbidden();
    });
});

describe('secções do menu', function () {
    it('cria e lista só as secções da loja', function () {
        $foreign = StoreCategory::factory()->create(['store_id' => $this->other->id]);

        asUser($this->owner)->test(ManageMenuSections::class)
            ->callAction('create', ['name' => 'Pratos', 'sort_order' => 1])
            ->assertHasNoActionErrors();

        $section = StoreCategory::query()->where('name', 'Pratos')->firstOrFail();

        expect($section->store_id)->toBe($this->store->id);

        asUser($this->owner)->test(ManageMenuSections::class)
            ->assertCanSeeTableRecords([$section])
            ->assertCanNotSeeTableRecords([$foreign]);
    });

    it('apagar uma secção não apaga os produtos', function () {
        $section = StoreCategory::factory()->create(['store_id' => $this->store->id]);
        $product = Product::factory()->create(['store_id' => $this->store->id, 'store_category_id' => $section->id]);

        asUser($this->owner)->test(ManageMenuSections::class)
            ->callTableAction('delete', $section);

        expect($product->fresh()->store_category_id)->toBeNull()
            ->and(Product::query()->whereKey($product->id)->exists())->toBeTrue();
    });
});

describe('opções do produto', function () {
    it('cria um grupo com opções e acréscimos em centavos', function () {
        $product = Product::factory()->create(['store_id' => $this->store->id]);

        asUser($this->owner)
            ->test(OptionGroupsRelationManager::class, ['ownerRecord' => $product, 'pageClass' => EditProduct::class])
            ->callAction(TestAction::make('create')->table(), [
                'name' => 'Tamanho', 'min_select' => 1, 'max_select' => 1, 'sort_order' => 0,
                'options' => [
                    ['name' => 'Pequeno', 'price_delta_minor' => '0', 'is_available' => true],
                    ['name' => 'Grande', 'price_delta_minor' => '25,50', 'is_available' => true],
                ],
            ])
            ->assertHasNoFormErrors();

        $group = OptionGroup::query()->with('options')->firstOrFail();

        expect($group->product_id)->toBe($product->id)
            ->and($group->options->pluck('price_delta_minor')->all())->toBe([0, 2550])
            ->and($group->isRequired())->toBeTrue();
    });

    it('recusa máximo abaixo do mínimo e mínimo maior do que as opções', function (array $override) {
        $product = Product::factory()->create(['store_id' => $this->store->id]);

        asUser($this->owner)
            ->test(OptionGroupsRelationManager::class, ['ownerRecord' => $product, 'pageClass' => EditProduct::class])
            ->callAction(TestAction::make('create')->table(), array_merge([
                'name' => 'Extras', 'min_select' => 0, 'max_select' => 2, 'sort_order' => 0,
                'options' => [['name' => 'Queijo', 'price_delta_minor' => '10', 'is_available' => true]],
            ], $override))
            ->assertHasFormErrors();

        expect(OptionGroup::query()->count())->toBe(0);
    })->with([
        'máximo abaixo do mínimo' => [['min_select' => 2, 'max_select' => 1]],
        'mínimo maior do que as opções' => [['min_select' => 3, 'max_select' => 3]],
        'acréscimo inválido' => [['options' => [['name' => 'Queijo', 'price_delta_minor' => 'x', 'is_available' => true]]]],
    ]);
});
