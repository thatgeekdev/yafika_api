<?php

use App\Enums\OrderStatus;
use App\Filament\Parceiro\Pages\EditStoreProfile;
use App\Filament\Parceiro\Resources\Orders\Pages\ViewOrder;
use App\Models\Order;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel('parceiro');
});

function memberOf(Store $store): User
{
    $user = User::factory()->create();
    StoreMember::factory()->create(['store_id' => $store->id, 'user_id' => $user->id]);

    return $user;
}

describe('acesso ao painel /parceiro', function () {
    it('o parceiro entra e vê só as suas lojas', function () {
        $mine = Store::factory()->create();
        $other = Store::factory()->create();
        $user = memberOf($mine);

        expect($user->canAccessPanel(Filament::getPanel('parceiro')))->toBeTrue()
            ->and($user->getTenants(Filament::getPanel('parceiro'))->pluck('id')->all())->toBe([$mine->id])
            ->and($user->canAccessTenant($mine))->toBeTrue()
            ->and($user->canAccessTenant($other))->toBeFalse();

        $this->actingAs($user)->get('/parceiro/'.$mine->slug)->assertOk();
        $this->actingAs($user)->get('/parceiro/'.$other->slug)->assertNotFound();
    });

    it('um utilizador sem loja não entra', function () {
        $user = User::factory()->create();

        expect($user->canAccessPanel(Filament::getPanel('parceiro')))->toBeFalse();
        $this->actingAs($user)->get('/parceiro')->assertForbidden();
    });

    it('a equipa Yafika não entra no painel do parceiro só por ser equipa', function () {
        $admin = User::factory()->create()->assignRole('admin');

        expect($admin->canAccessPanel(Filament::getPanel('parceiro')))->toBeFalse();
    });
});

describe('loja', function () {
    it('pausar pedidos grava e fica na auditoria', function () {
        $store = Store::factory()->create(['is_paused' => false]);
        $user = memberOf($store);
        $this->actingAs($user);
        Filament::setTenant($store);

        Livewire::test(EditStoreProfile::class)
            ->fillForm(['is_paused' => true, 'address_line' => $store->address_line])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($store->fresh()->is_paused)->toBeTrue()
            ->and(App\Models\AuditLog::query()->where('action', 'store.updated')->exists())->toBeTrue();
    });
});

describe('fila de pedidos', function () {
    it('o parceiro aceita um pedido da sua loja', function () {
        $store = Store::factory()->create();
        $user = memberOf($store);
        $order = Order::factory()->create(['store_id' => $store->id, 'status' => OrderStatus::PendingPartner->value]);
        $this->actingAs($user);
        Filament::setTenant($store);

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->callAction('accept', ['minutes' => 20])
            ->assertNotified();

        expect($order->fresh()->status)->toBe(OrderStatus::Accepted)
            ->and($order->fresh()->estimated_prep_minutes)->toBe(20);
    });

    it('não vê pedidos de outra loja nem entra noutra loja', function () {
        $store = Store::factory()->create();
        $other = Store::factory()->create();
        $user = memberOf($store);
        $mine = Order::factory()->create(['store_id' => $store->id]);
        $theirs = Order::factory()->create(['store_id' => $other->id]);

        $this->actingAs($user);
        $this->get("/parceiro/{$store->slug}/orders/{$mine->id}")->assertOk();
        $this->get("/parceiro/{$store->slug}/orders/{$theirs->id}")->assertNotFound();
        $this->get("/parceiro/{$other->slug}/orders/{$theirs->id}")->assertNotFound();
    });
});
