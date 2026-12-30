<?php

use App\Enums\OrderStatus;
use App\Enums\RoleName;
use App\Models\Address;
use App\Models\City;
use App\Models\CourierPresence;
use App\Models\DeliveryPricingRule;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Product;
use App\Models\ServiceZone;
use App\Models\Store;
use App\Models\StoreHour;
use App\Models\StoreMember;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

/**
 * O caminho crítico inteiro, só pela API: cotação → pedido → loja → entregador →
 * código → razão → liquidação. Se isto passar, o produto faz o que promete.
 */
it('takes an order from the quote to the weekly settlement', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    // Cidade, zona, preço de entrega, loja aberta com comissão de 10 % e um produto.
    $city = City::factory()->active()->create();
    ServiceZone::factory()->create(['city_id' => $city->id]);
    DeliveryPricingRule::factory()->published()->create();

    $store = Store::factory()->create(['city_id' => $city->id, 'latitude' => -19.83, 'longitude' => 34.85]);
    $store->partner->update(['commission_bps' => 1000]);
    foreach (range(1, 7) as $day) {
        StoreHour::factory()->create(['store_id' => $store->id, 'day_of_week' => $day, 'opens_at' => '00:00:00', 'closes_at' => '23:59:00']);
    }
    $product = Product::factory()->create(['store_id' => $store->id, 'price_minor' => 35000]);

    $customer = User::factory()->create();
    $address = Address::factory()->for($customer)->create(['latitude' => -19.85, 'longitude' => 34.85]);
    $staff = User::factory()->create();
    StoreMember::factory()->create(['store_id' => $store->id, 'user_id' => $staff->id]);
    $operator = User::factory()->create()->assignRole(RoleName::Operador->value);
    $admin = User::factory()->create()->assignRole(RoleName::Admin->value);
    $courier = approvedCourier();
    CourierPresence::query()->create(['user_id' => $courier->id, 'is_online' => true, 'online_since' => now(), 'located_at' => now(), 'latitude' => -19.84, 'longitude' => 34.85]);

    // 1. O cliente pede cotação e faz o pedido em numerário.
    Sanctum::actingAs($customer);
    $quoteId = $this->postJson('/api/v1/quotes', [
        'store_id' => $store->id, 'address_id' => $address->id, 'items' => [['product_id' => $product->id, 'quantity' => 2]],
    ])->assertCreated()->json('data.id');

    $placed = $this->postJson('/api/v1/orders', ['quote_id' => $quoteId, 'payment_method' => 'cash'], ['Idempotency-Key' => 'e2e-chave-0001'])->assertCreated();
    $orderId = $placed->json('data.id');
    $total = $placed->json('data.total_minor');

    expect($placed->json('data.status'))->toBe('pending_partner')
        ->and($total)->toBe(70000 + $placed->json('data.delivery_fee_minor'));

    // 2. A loja é avisada e trata do pedido.
    expect(UserNotification::query()->where('user_id', $staff->id)->where('type', 'store_new_order')->exists())->toBeTrue();

    Sanctum::actingAs($staff);
    $this->getJson('/api/v1/partner/orders')->assertOk()->assertJsonPath('meta.pending_count', 1);
    $this->postJson("/api/v1/partner/orders/{$orderId}/accept", ['estimated_prep_minutes' => 20])->assertOk();
    $this->postJson("/api/v1/partner/orders/{$orderId}/preparing")->assertOk();
    $this->postJson("/api/v1/partner/orders/{$orderId}/ready")->assertOk();

    // 3. A equipa vê a entrega sem entregador e oferece-a.
    Sanctum::actingAs($operator);
    $delivery = $this->getJson('/api/v1/admin/deliveries')->assertOk()->json('data.0');
    expect($delivery['order_number'])->toBe(Order::query()->find($orderId)->number);
    $this->postJson("/api/v1/admin/deliveries/{$delivery['id']}/offer", ['courier_id' => $courier->id])->assertCreated();

    // 4. O entregador aceita e percorre os passos.
    Sanctum::actingAs($courier);
    $offerId = $this->getJson('/api/v1/courier/offers')->assertOk()->json('data.0.id');
    $this->postJson("/api/v1/courier/offers/{$offerId}/accept")->assertOk();
    $this->postJson("/api/v1/courier/deliveries/{$delivery['id']}/arrived-store")->assertOk();
    $this->postJson("/api/v1/courier/deliveries/{$delivery['id']}/picked-up")->assertOk();
    $this->postJson("/api/v1/courier/deliveries/{$delivery['id']}/arrived-destination")->assertOk();

    // 5. O cliente vê o código; um código errado não fecha a entrega, o certo fecha.
    Sanctum::actingAs($customer);
    $code = $this->getJson("/api/v1/orders/{$orderId}/delivery")->assertOk()->assertJsonPath('data.courier.name', $courier->name)->json('data.code');
    expect($code)->toMatch('/^\d{4}$/');
    expect(UserNotification::query()->where('user_id', $customer->id)->where('type', 'order_picked_up')->exists())->toBeTrue();

    Sanctum::actingAs($courier);
    $wrong = $code === '0000' ? '1111' : '0000';
    $this->postJson("/api/v1/courier/deliveries/{$delivery['id']}/complete", ['code' => $wrong])->assertStatus(422)->assertJsonPath('error.code', 'code_invalid');
    $this->postJson("/api/v1/courier/deliveries/{$delivery['id']}/complete", ['code' => $code])
        ->assertOk()->assertJsonPath('data.order_status', 'completed');

    // 6. O pedido está concluído, o numerário está com o entregador e o razão fecha a zero.
    expect(Order::query()->find($orderId)->status)->toBe(OrderStatus::Completed);

    $entries = LedgerEntry::query()->where('order_id', $orderId)->get();
    expect($entries->where('direction', 'debit')->sum('amount_minor'))->toBe($total)
        ->and($entries->where('direction', 'credit')->sum('amount_minor'))->toBe($total)
        ->and($entries->where('account_type', 'store')->sum('amount_minor'))->toBe(63000);

    $this->getJson('/api/v1/courier/cash')->assertOk()->assertJsonPath('data.held_minor', $total);

    // 7. O cliente avalia e a média da loja aparece.
    Sanctum::actingAs($customer);
    $this->postJson("/api/v1/orders/{$orderId}/rating", ['store_rating' => 5, 'courier_rating' => 4])->assertCreated();
    $this->getJson("/api/v1/stores/{$store->id}")->assertJsonPath('data.rating_average', 5)->assertJsonPath('data.rating_count', 1);

    // 8. Passada a semana, a administração liquida a loja e o entregador.
    $weekStart = now('Africa/Maputo')->startOfWeek()->toDateString();
    $this->travelTo(now()->addDays(8));

    Sanctum::actingAs($admin);
    $storeBatch = $this->postJson('/api/v1/admin/settlements', ['kind' => 'store', 'week_start' => $weekStart])->assertCreated();
    expect($storeBatch->json('data.total_net_minor'))->toBe(63000);

    $courierBatch = $this->postJson('/api/v1/admin/settlements', ['kind' => 'courier', 'week_start' => $weekStart])->assertCreated();
    $line = $courierBatch->json('data.lines_detail.0');
    // O entregador ainda tem o numerário: o que ganhou é descontado do que se lhe deve.
    expect($line['cash_deducted_minor'])->toBe($line['gross_minor'])->and($line['net_minor'])->toBe(0);

    $this->postJson('/api/v1/admin/settlements/'.$storeBatch->json('data.id').'/paid', ['reference' => 'TRF-E2E'])->assertOk()->assertJsonPath('data.status', 'paid');
});
