<?php

use App\Enums\PartnerStatus;
use App\Enums\StoreMemberRole;
use App\Models\City;
use App\Models\Partner;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Cada tentativa de violar uma restrição corre num savepoint, para não
 * abortar a transacção do teste.
 */
function violates(Closure $callback): void
{
    expect(fn () => DB::transaction($callback))->toThrow(QueryException::class);
}

it('creates a partner with several stores in the same city', function () {
    $partner = Partner::factory()->create(['name' => 'Padaria Beira Lda']);
    $city = City::factory()->active()->create();

    Store::factory()->count(2)->for($partner)->create(['city_id' => $city->id]);

    expect($partner->stores)->toHaveCount(2)
        ->and($partner->status)->toBe(PartnerStatus::Active)
        ->and($partner->commission_bps)->toBeNull();
});

it('keeps the commission empty until it is set and within 0 to 100 percent', function () {
    $partner = Partner::factory()->create(['commission_bps' => 1500]);

    expect($partner->fresh()->commission_bps)->toBe(1500);

    violates(fn () => Partner::factory()->create(['commission_bps' => 10001]));
    violates(fn () => Partner::factory()->create(['commission_bps' => -1]));
});

it('refuses an invalid NUIT and a repeated NUIT', function () {
    Partner::factory()->create(['nuit' => '400123456']);

    violates(fn () => Partner::factory()->create(['nuit' => '400123456']));
    violates(fn () => Partner::factory()->create(['nuit' => '12345']));
});

it('refuses a status that does not exist', function () {
    // Directamente na tabela: o cast do modelo recusaria o valor antes da base de dados.
    violates(fn () => DB::table('partners')->insert([
        'name' => 'Parceiro X', 'status' => 'banido', 'created_at' => now(), 'updated_at' => now(),
    ]));
});

it('refuses impossible or half coordinates', function () {
    violates(fn () => Store::factory()->create(['latitude' => 91, 'longitude' => 34.8]));
    violates(fn () => Store::factory()->create(['latitude' => -19.8, 'longitude' => 181]));
    violates(fn () => Store::factory()->create(['latitude' => -19.8, 'longitude' => null]));

    expect(Store::factory()->create(['latitude' => null, 'longitude' => null])->latitude)->toBeNull();
});

it('refuses a phone that is not Mozambican E.164 and a repeated slug', function () {
    violates(fn () => Store::factory()->create(['phone' => '841234567']));

    $store = Store::factory()->create();
    violates(fn () => Store::factory()->create(['slug' => $store->slug]));
});

it('does not delete a partner or a city that still has stores', function () {
    $store = Store::factory()->create();

    violates(fn () => $store->partner->delete());
    violates(fn () => $store->city->delete());
});

it('puts a user in several stores but only once in each', function () {
    $user = User::factory()->create();
    $stores = Store::factory()->count(2)->create();

    foreach ($stores as $store) {
        StoreMember::factory()->create(['store_id' => $store->id, 'user_id' => $user->id]);
    }

    expect($user->storeMemberships)->toHaveCount(2);

    violates(fn () => StoreMember::factory()->create(['store_id' => $stores[0]->id, 'user_id' => $user->id]));
});

it('knows the role of each member and refuses an unknown role', function () {
    $store = Store::factory()->create();
    $owner = StoreMember::factory()->create(['store_id' => $store->id]);
    $staff = StoreMember::factory()->staff()->create(['store_id' => $store->id]);

    expect($owner->role)->toBe(StoreMemberRole::Owner)
        ->and($staff->role)->toBe(StoreMemberRole::Staff)
        ->and($store->members)->toHaveCount(2);

    violates(fn () => DB::table('store_members')->insert([
        'store_id' => $store->id, 'user_id' => User::factory()->create()->id, 'role' => 'gerente',
        'created_at' => now(), 'updated_at' => now(),
    ]));
});

it('only shows published stores of active partners in active cities', function () {
    $visible = Store::factory()->create();
    Store::factory()->unpublished()->create();
    Store::factory()->for(Partner::factory()->pending())->create();
    Store::factory()->for(Partner::factory()->suspended())->create();
    Store::factory()->for(City::factory()->state(['is_active' => false]))->create();

    expect(Store::query()->visible()->pluck('id')->all())->toBe([$visible->id])
        ->and($visible->isVisible())->toBeTrue()
        ->and(Store::query()->count())->toBe(5);
});

it('removes the memberships when the store is removed', function () {
    $member = StoreMember::factory()->create();

    $member->store->delete();

    expect(StoreMember::query()->count())->toBe(0);
});
