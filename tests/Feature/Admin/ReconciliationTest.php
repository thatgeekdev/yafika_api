<?php

use App\Enums\DeliveryStatus;
use App\Enums\OrderActor;
use App\Enums\OrderStatus;
use App\Enums\RoleName;
use App\Enums\StoreMemberRole;
use App\Filament\Parceiro\Resources\Orders\Pages\ViewOrder as PartnerViewOrder;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Support\Painel;
use App\Filament\Widgets\RankingTable;
use App\Models\Address;
use App\Models\City;
use App\Models\Delivery;
use App\Models\DeliveryPricingRule;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Product;
use App\Models\ServiceZone;
use App\Models\Store;
use App\Models\StoreHour;
use App\Models\StoreMember;
use App\Models\User;
use App\Services\DirectPayments\DirectPaymentService;
use App\Services\Orders\OrderTransitionService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Crypt;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

/**
 * Do pedido ao dinheiro: a mesma encomenda directa, do cliente ao entregador, e os números que a API,
 * o razão financeiro, as vistas do painel e os dashboards mostram têm de ser exactamente os mesmos.
 */
it('o dinheiro de um pedido directo bate certo na API, no razão, nas vistas e nos dashboards', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $city = City::factory()->active()->create();
    ServiceZone::factory()->create(['city_id' => $city->id]);
    $store = Store::factory()->create(['city_id' => $city->id, 'latitude' => -19.83, 'longitude' => 34.85, 'mpesa_number' => '+258841234567']);
    foreach (range(1, 7) as $day) {
        StoreHour::factory()->create(['store_id' => $store->id, 'day_of_week' => $day, 'opens_at' => '00:00:00', 'closes_at' => '23:59:00']);
    }
    DeliveryPricingRule::factory()->published()->create();

    $owner = User::factory()->create();
    StoreMember::query()->create(['store_id' => $store->id, 'user_id' => $owner->id, 'role' => StoreMemberRole::Owner->value]);
    $customer = User::factory()->create();
    $address = Address::factory()->for($customer)->create(['latitude' => -19.85, 'longitude' => 34.85]);
    $product = Product::factory()->create(['store_id' => $store->id, 'price_minor' => 35000]);

    // 1. O cliente pede 2 unidades e escolhe pagamento directo.
    Sanctum::actingAs($customer);
    $quote = $this->postJson('/api/v1/quotes', ['store_id' => $store->id, 'address_id' => $address->id, 'items' => [['product_id' => $product->id, 'quantity' => 2]]])->assertCreated()->json('data.id');
    $order = Order::query()->findOrFail($this->postJson('/api/v1/orders', ['quote_id' => $quote, 'payment_method' => 'direct'], ['Idempotency-Key' => 'reconc-0001'])->assertCreated()->json('data.id'));

    expect($order->items_subtotal_minor)->toBe(70000)
        ->and($order->items_subtotal_minor + $order->delivery_fee_minor)->toBe($order->total_minor)
        ->and((int) $order->items()->sum('line_total_minor'))->toBe(70000);

    // 2. O cliente paga à loja; a loja confirma e segue o pedido.
    $this->postJson("/api/v1/orders/{$order->id}/payment-reference", ['reference' => 'MP240101A'])->assertOk();
    app(DirectPaymentService::class)->confirmProducts($owner, $order);
    $order->refresh()->forceFill(['commission_bps' => 1000, 'commission_minor' => 7000, 'store_amount_minor' => 63000])->save();
    app(OrderTransitionService::class)->transition($order, OrderStatus::Accepted, OrderActor::Partner, $owner, null, ['estimated_prep_minutes' => 15]);
    foreach ([OrderStatus::Preparing, OrderStatus::ReadyForPickup] as $step) {
        app(OrderTransitionService::class)->transition($order, $step, OrderActor::Partner, $owner);
    }

    // 3. O entregador entrega e cobra só a entrega, em numerário.
    $courier = approvedCourier();
    $delivery = Delivery::query()->where('order_id', $order->id)->firstOrFail();
    $delivery->forceFill(['courier_id' => $courier->id, 'status' => DeliveryStatus::AtDestination, 'code_encrypted' => Crypt::encryptString('4821')])->save();
    Sanctum::actingAs($courier);
    $this->postJson("/api/v1/courier/deliveries/{$delivery->id}/complete", ['code' => '4821'])->assertOk();

    $order->refresh();
    $platformDelivery = $order->delivery_fee_minor - $order->courier_amount_minor;

    // 4. Invariantes do pedido: nada se perde nem se inventa.
    expect($order->status)->toBe(OrderStatus::Completed)
        ->and($order->commission_minor + $order->store_amount_minor)->toBe($order->items_subtotal_minor)
        ->and($order->courier_amount_minor + $platformDelivery)->toBe($order->delivery_fee_minor)
        ->and($platformDelivery)->toBeGreaterThanOrEqual(0)
        ->and(LedgerEntry::query()->where('order_id', $order->id)->exists())->toBeTrue();

    // 5. O que o painel da Yafika mostra é isto mesmo.
    Filament::setCurrentPanel('admin');
    auth()->shouldUse('web');
    $this->actingAs(User::factory()->create()->assignRole(RoleName::Admin->value), 'web');

    Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
        ->assertSee(Painel::mt($order->total_minor))
        ->assertSee(Painel::mt($order->items_subtotal_minor))
        ->assertSee(Painel::mt($order->delivery_fee_minor))
        ->assertSee(Painel::mt($order->commission_minor))
        ->assertSee(Painel::mt($order->store_amount_minor))
        ->assertSee(Painel::mt($order->courier_amount_minor))
        ->assertSee(Painel::mt($platformDelivery))
        ->assertSee('MP240101A')
        ->assertSee('Confirmado');

    // 6. O dashboard soma o mesmo dinheiro, por forma de pagamento.
    $filters = ['preset' => '7d'];
    Livewire::test(RankingTable::class, ['scope' => 'admin', 'ranking' => 'money', 'pageFilters' => $filters])
        ->assertSee(Painel::mt($order->items_subtotal_minor))
        ->assertSee(Painel::mt($order->delivery_fee_minor))
        ->assertSee(Painel::mt($order->commission_minor))
        ->assertSee(Painel::mt($platformDelivery))
        ->assertSee(Painel::mt($order->total_minor));

    // 7. A loja só vê o que é seu: produtos, comissão e líquido; a entrega fica de fora.
    Filament::setCurrentPanel('parceiro');
    auth()->shouldUse('web');
    $this->actingAs($owner, 'web');
    Filament::setTenant($store);

    Livewire::test(PartnerViewOrder::class, ['record' => $order->getKey()])
        ->assertSee(Painel::mt($order->items_subtotal_minor))
        ->assertSee(Painel::mt($order->commission_minor))
        ->assertSee(Painel::mt($order->store_amount_minor))
        ->assertDontSee('Fica com a Yafika');

    Livewire::test(RankingTable::class, ['scope' => 'store', 'ranking' => 'money', 'pageFilters' => $filters])
        ->assertSee(Painel::mt($order->store_amount_minor))
        ->assertDontSee('entregadores');
});
