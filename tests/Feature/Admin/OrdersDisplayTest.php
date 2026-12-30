<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\RoleName;
use App\Enums\StoreMemberRole;
use App\Filament\Parceiro\Resources\Orders\Pages\ListOrders as PartnerListOrders;
use App\Filament\Parceiro\Resources\Orders\Pages\ViewOrder as PartnerViewOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use App\Services\DirectPayments\DirectPaymentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->store = Store::factory()->create(['name' => 'Maputo Food']);

    $this->order = Order::factory()->create([
        'store_id' => $this->store->id,
        'status' => OrderStatus::PendingPartner->value,
        'payment_method' => PaymentMethod::Direct->value,
        'items_subtotal_minor' => 70000, 'delivery_fee_minor' => 15782, 'total_minor' => 85782,
        'courier_amount_minor' => 12626, 'commission_bps' => 1000, 'commission_minor' => 7000, 'store_amount_minor' => 63000,
    ]);
    OrderItem::query()->create([
        'order_id' => $this->order->id, 'name' => 'Frango grelhado', 'quantity' => 2, 'base_price_minor' => 30000,
        'options' => [['option_id' => 1, 'group' => 'Molho', 'name' => 'Piri-piri', 'price_delta_minor' => 5000]],
        'unit_price_minor' => 35000, 'line_total_minor' => 70000,
    ]);
    app(DirectPaymentService::class)->createParts($this->order);
});

function ordersAdmin(object $test, RoleName $role = RoleName::Admin): void
{
    Filament::setCurrentPanel('admin');
    $test->actingAs(User::factory()->create()->assignRole($role->value));
}

function ordersMember(object $test, StoreMemberRole $role): void
{
    $user = User::factory()->create();
    StoreMember::query()->create(['store_id' => $test->store->id, 'user_id' => $user->id, 'role' => $role->value]);
    Filament::setCurrentPanel('parceiro');
    $test->actingAs($user);
    Filament::setTenant($test->store);
}

it('a lista de pedidos da Yafika mostra produtos, entrega e total (nunca 0,00 MT)', function () {
    ordersAdmin($this);

    Livewire::test(ListOrders::class)
        ->assertCanSeeTableRecords([$this->order])
        ->assertSee('700,00 MT')
        ->assertSee('157,82 MT')
        ->assertSee('857,82 MT');
});

it('a vista do pedido separa o que se paga à loja e ao entregador, com a repartição', function () {
    ordersAdmin($this);

    Livewire::test(ViewOrder::class, ['record' => $this->order->getKey()])
        ->assertSee('Loja')
        ->assertSee('Entregador, em numerário')
        ->assertSee('Total do pedido')
        ->assertSee('857,82 MT')
        ->assertSee('Comissão da Yafika (10 %)')
        ->assertSee('70,00 MT')
        ->assertSee('630,00 MT')
        ->assertSee('126,26 MT')
        ->assertSee('Frango grelhado')
        ->assertSee('Piri-piri')
        ->assertSee('Loja (M-Pesa)')
        ->assertSee('Entregador (numerário)');
});

it('o operador vê o pedido mas não a comissão nem a parte da Yafika', function () {
    ordersAdmin($this, RoleName::Operador);

    Livewire::test(ViewOrder::class, ['record' => $this->order->getKey()])
        ->assertSee('857,82 MT')
        ->assertDontSee('Comissão da Yafika (10 %)')
        ->assertDontSee('Fica com a Yafika');
});

it('a lista da loja mostra os produtos e o estado do pagamento à loja', function () {
    ordersMember($this, StoreMemberRole::Owner);

    Livewire::test(PartnerListOrders::class)
        ->assertCanSeeTableRecords([$this->order])
        ->assertSee('700,00 MT')
        ->assertSee('Loja: à espera')
        ->assertDontSee('857,82 MT');
});

it('o dono da loja vê comissão e líquido, o pessoal só vê os produtos', function () {
    ordersMember($this, StoreMemberRole::Owner);
    Livewire::test(PartnerViewOrder::class, ['record' => $this->order->getKey()])
        ->assertSee('Comissão da Yafika (10 %)')
        ->assertSee('630,00 MT')
        ->assertDontSee('857,82 MT');

    ordersMember($this, StoreMemberRole::Staff);
    Livewire::test(PartnerViewOrder::class, ['record' => $this->order->getKey()])
        ->assertSee('700,00 MT')
        ->assertDontSee('Comissão da Yafika')
        ->assertDontSee('Fica consigo');
});
