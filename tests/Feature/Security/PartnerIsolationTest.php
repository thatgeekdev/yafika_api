<?php

use App\Enums\StoreMemberRole;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Duas lojas de parceiros diferentes, cada uma com dono, funcionário e produto.
 * Tudo o que um membro da loja A tente fazer na loja B tem de falhar.
 */
beforeEach(function () {
    $this->storeA = Store::factory()->create(['name' => 'Loja A']);
    $this->storeB = Store::factory()->create(['name' => 'Loja B']);

    $this->ownerA = User::factory()->create();
    $this->staffA = User::factory()->create();
    $this->ownerB = User::factory()->create();

    StoreMember::factory()->create(['store_id' => $this->storeA->id, 'user_id' => $this->ownerA->id]);
    StoreMember::factory()->staff()->create(['store_id' => $this->storeA->id, 'user_id' => $this->staffA->id]);
    StoreMember::factory()->create(['store_id' => $this->storeB->id, 'user_id' => $this->ownerB->id]);

    $this->productA = Product::factory()->create(['store_id' => $this->storeA->id]);
    $this->productB = Product::factory()->create(['store_id' => $this->storeB->id]);
});

it('lets the owner of a store see and change it, and the staff only pause it', function () {
    expect(Gate::forUser($this->ownerA)->allows('view', $this->storeA))->toBeTrue()
        ->and(Gate::forUser($this->ownerA)->allows('update', $this->storeA))->toBeTrue()
        ->and(Gate::forUser($this->ownerA)->allows('manageMembers', $this->storeA))->toBeTrue()
        ->and(Gate::forUser($this->staffA)->allows('view', $this->storeA))->toBeTrue()
        ->and(Gate::forUser($this->staffA)->allows('pause', $this->storeA))->toBeTrue()
        ->and(Gate::forUser($this->staffA)->allows('update', $this->storeA))->toBeFalse()
        ->and(Gate::forUser($this->staffA)->allows('manageMembers', $this->storeA))->toBeFalse();
});

it('denies a member of store A every action on store B', function (string $ability) {
    foreach ([$this->ownerA, $this->staffA] as $user) {
        expect(Gate::forUser($user)->allows($ability, $this->storeB))->toBeFalse();
    }
})->with(['view', 'pause', 'update', 'manageMembers']);

it('lets staff and owners manage the products of their own store', function () {
    foreach ([$this->ownerA, $this->staffA] as $user) {
        expect(Gate::forUser($user)->allows('view', $this->productA))->toBeTrue()
            ->and(Gate::forUser($user)->allows('update', $this->productA))->toBeTrue()
            ->and(Gate::forUser($user)->allows('toggleAvailability', $this->productA))->toBeTrue()
            ->and(Gate::forUser($user)->allows('create', [Product::class, $this->storeA]))->toBeTrue();
    }

    expect(Gate::forUser($this->ownerA)->allows('delete', $this->productA))->toBeTrue()
        ->and(Gate::forUser($this->staffA)->allows('delete', $this->productA))->toBeFalse();
});

it('denies a member of store A every action on the products of store B', function (string $ability) {
    foreach ([$this->ownerA, $this->staffA] as $user) {
        expect(Gate::forUser($user)->allows($ability, $this->productB))->toBeFalse();
    }
})->with(['view', 'update', 'toggleAvailability', 'delete']);

it('denies creating a product in someone else\'s store', function () {
    foreach ([$this->ownerA, $this->staffA] as $user) {
        expect(Gate::forUser($user)->allows('create', [Product::class, $this->storeB]))->toBeFalse();
    }
});

it('denies a customer with no store anything on stores and products', function () {
    $customer = User::factory()->create();

    foreach (['view', 'pause', 'update', 'manageMembers'] as $ability) {
        expect(Gate::forUser($customer)->allows($ability, $this->storeA))->toBeFalse();
    }
    foreach (['view', 'update', 'toggleAvailability', 'delete'] as $ability) {
        expect(Gate::forUser($customer)->allows($ability, $this->productA))->toBeFalse();
    }
});

it('gives a person who works in two stores the right role in each', function () {
    $user = User::factory()->create();
    StoreMember::factory()->create(['store_id' => $this->storeA->id, 'user_id' => $user->id, 'role' => StoreMemberRole::Staff->value]);
    StoreMember::factory()->create(['store_id' => $this->storeB->id, 'user_id' => $user->id, 'role' => StoreMemberRole::Owner->value]);

    expect($user->roleInStore($this->storeA))->toBe(StoreMemberRole::Staff)
        ->and($user->roleInStore($this->storeB))->toBe(StoreMemberRole::Owner)
        ->and(Gate::forUser($user)->allows('update', $this->storeA))->toBeFalse()
        ->and(Gate::forUser($user)->allows('update', $this->storeB))->toBeTrue();
});

it('lists only the stores and products a member belongs to', function () {
    expect(Store::query()->managedBy($this->ownerA)->pluck('id')->all())->toBe([$this->storeA->id])
        ->and(Store::query()->managedBy($this->ownerB)->pluck('id')->all())->toBe([$this->storeB->id])
        ->and(Product::query()->managedBy($this->staffA)->pluck('id')->all())->toBe([$this->productA->id])
        ->and(Store::query()->managedBy(User::factory()->create())->count())->toBe(0)
        ->and(Product::query()->managedBy(User::factory()->create())->count())->toBe(0);
});

it('can see its own store even when it is still a draft, and a stranger cannot', function () {
    $draft = Store::factory()->unpublished()->create();
    $owner = User::factory()->create();
    StoreMember::factory()->create(['store_id' => $draft->id, 'user_id' => $owner->id]);

    expect(Gate::forUser($owner)->allows('view', $draft))->toBeTrue()
        ->and(Gate::forUser($this->ownerA)->allows('view', $draft))->toBeFalse();
});

it('takes away every write from the members of a suspended partner, but keeps reading', function () {
    $suspended = Store::factory()->for(Partner::factory()->suspended())->create();
    $product = Product::factory()->create(['store_id' => $suspended->id]);
    $owner = User::factory()->create();
    StoreMember::factory()->create(['store_id' => $suspended->id, 'user_id' => $owner->id]);

    expect(Gate::forUser($owner)->allows('view', $suspended))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('view', $product))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('update', $suspended))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('pause', $suspended))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('update', $product))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('delete', $product))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('create', [Product::class, $suspended]))->toBeFalse();
});

it('does not turn the global role "parceiro" or any other role into access to a store', function () {
    app(Database\Seeders\RolesAndPermissionsSeeder::class)->run();
    $user = User::factory()->create();
    $user->assignRole('parceiro');
    $user->assignRole('admin');

    expect(Gate::forUser($user)->allows('view', $this->storeA))->toBeFalse()
        ->and(Gate::forUser($user)->allows('update', $this->productA))->toBeFalse();
});
