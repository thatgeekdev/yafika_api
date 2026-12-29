<?php

use App\Enums\DeliveryStatus;
use App\Enums\OrderActor;
use App\Enums\OrderStatus;
use App\Enums\PaymentPartStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\ApiException;
use App\Models\Address;
use App\Models\City;
use App\Models\Delivery;
use App\Models\DeliveryPricingRule;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\PaymentPart;
use App\Models\Product;
use App\Models\Receipt;
use App\Models\ServiceZone;
use App\Models\Store;
use App\Models\StoreHour;
use App\Models\StoreMember;
use App\Models\User;
use App\Services\DirectPayments\DirectPaymentService;
use App\Services\Orders\OrderTransitionService;
use App\Services\Settlements\SettlementService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Crypt;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $city = City::factory()->active()->create();
    ServiceZone::factory()->create(['city_id' => $city->id]);

    $this->store = Store::factory()->create([
        'city_id' => $city->id, 'latitude' => -19.83, 'longitude' => 34.85,
        'mpesa_number' => '+258841234567', 'mpesa_holder' => 'Loja do Povo',
    ]);
    foreach (range(1, 7) as $day) {
        StoreHour::factory()->create(['store_id' => $this->store->id, 'day_of_week' => $day, 'opens_at' => '00:00:00', 'closes_at' => '23:59:00']);
    }
    DeliveryPricingRule::factory()->published()->create();

    $this->staff = User::factory()->create();
    StoreMember::factory()->create(['store_id' => $this->store->id, 'user_id' => $this->staff->id]);

    $this->customer = User::factory()->create(['name' => 'Elton Mucavele']);
    $this->address = Address::factory()->for($this->customer)->create(['latitude' => -19.85, 'longitude' => 34.85]);
    $this->product = Product::factory()->create(['store_id' => $this->store->id, 'price_minor' => 35000]);

    Sanctum::actingAs($this->customer);
});

function directOrder(object $test, string $key = 'directo-0001'): Illuminate\Testing\TestResponse
{
    $quote = $test->postJson('/api/v1/quotes', [
        'store_id' => $test->store->id,
        'address_id' => $test->address->id,
        'items' => [['product_id' => $test->product->id, 'quantity' => 2]],
    ])->assertCreated()->json('data.id');

    return $test->postJson('/api/v1/orders', ['quote_id' => $quote, 'payment_method' => 'direct'], ['Idempotency-Key' => $key]);
}

it('places a direct order with the two payments clearly split', function () {
    $response = directOrder($this)->assertCreated()
        ->assertJsonPath('data.status', 'pending_partner')
        ->assertJsonPath('data.payment_method', 'direct')
        ->assertJsonPath('data.payment_split.pay_to.mpesa_number', '+258841234567')
        ->assertJsonPath('data.payment_split.pay_to.mpesa_holder', 'Loja do Povo')
        ->assertJsonPath('data.payment_split.parts.0.kind', 'products')
        ->assertJsonPath('data.payment_split.parts.0.amount_minor', 70000)
        ->assertJsonPath('data.payment_split.parts.0.status', 'pending')
        ->assertJsonPath('data.payment_split.parts.1.kind', 'delivery')
        ->assertJsonPath('data.payment_split.parts.1.method', 'cash');

    $fee = $response->json('data.delivery_fee_minor');
    expect($response->json('data.payment_split.parts.1.amount_minor'))->toBe($fee)
        ->and($response->json('data.total_minor'))->toBe(70000 + $fee)
        ->and(PaymentPart::query()->count())->toBe(2);
});

it('refuses direct payment when the store has no M-Pesa number', function () {
    $this->store->update(['mpesa_number' => null]);

    directOrder($this)->assertStatus(409)->assertJsonPath('error.code', 'store_payment_not_configured');

    expect(Order::query()->count())->toBe(0);
});

it('does not let the store accept before confirming the payment', function () {
    $order = Order::query()->findOrFail(directOrder($this)->json('data.id'));

    expect(fn () => app(OrderTransitionService::class)->transition($order, OrderStatus::Accepted, OrderActor::Partner, $this->staff, null, ['estimated_prep_minutes' => 20]))
        ->toThrow(ApiException::class, 'Confirme primeiro');

    $this->postJson("/api/v1/orders/{$order->id}/payment-reference", ['reference' => 'ab12cd34'])->assertOk()->assertJsonPath('data.status', 'submitted');

    expect(fn () => app(OrderTransitionService::class)->transition($order, OrderStatus::Accepted, OrderActor::Partner, $this->staff))
        ->toThrow(ApiException::class);
});

it('validates and protects the M-Pesa reference', function () {
    $order = Order::query()->findOrFail(directOrder($this)->json('data.id'));

    $this->postJson("/api/v1/orders/{$order->id}/payment-reference", ['reference' => 'abc'])->assertStatus(422)->assertJsonPath('error.code', 'invalid_reference');
    $this->postJson("/api/v1/orders/{$order->id}/payment-reference", ['reference' => 'ab 12 cd 34'])->assertOk()->assertJsonPath('data.reference', 'AB12CD34');

    // A mesma referência não serve a outro pedido da mesma loja.
    $other = Order::query()->findOrFail(directOrder($this, 'directo-0002')->json('data.id'));
    $this->postJson("/api/v1/orders/{$other->id}/payment-reference", ['reference' => 'AB12CD34'])->assertStatus(409)->assertJsonPath('error.code', 'reference_already_used');

    // Outro cliente não mexe no pedido de ninguém.
    Sanctum::actingAs(User::factory()->create());
    $this->postJson("/api/v1/orders/{$order->id}/payment-reference", ['reference' => 'ZZ99ZZ99'])->assertNotFound();
});

it('lets the store ask for a corrected reference', function () {
    $order = Order::query()->findOrFail(directOrder($this)->json('data.id'));
    $this->postJson("/api/v1/orders/{$order->id}/payment-reference", ['reference' => 'WRONG111'])->assertOk();

    app(DirectPaymentService::class)->rejectProducts($this->staff, $order, 'Não vejo esta referência.');

    $this->getJson("/api/v1/orders/{$order->id}")
        ->assertJsonPath('data.payment_split.parts.0.status', 'rejected')
        ->assertJsonPath('data.payment_split.parts.0.rejection_note', 'Não vejo esta referência.');

    $this->postJson("/api/v1/orders/{$order->id}/payment-reference", ['reference' => 'RIGHT222'])->assertOk()->assertJsonPath('data.status', 'submitted');
});

it('runs the whole flow with a numbered receipt for each part', function () {
    $order = Order::query()->findOrFail(directOrder($this)->json('data.id'));

    $this->postJson("/api/v1/orders/{$order->id}/payment-reference", ['reference' => 'MP240101A'])->assertOk();
    app(DirectPaymentService::class)->confirmProducts($this->staff, $order);

    $productsReceipt = Receipt::query()->where('kind', 'products')->sole();
    expect($productsReceipt->number)->toMatch('/^YF-\d{4}-\d{6}$/')
        ->and($productsReceipt->amount_minor)->toBe(70000)
        ->and($productsReceipt->payer_name)->toBe('Elton Mucavele')
        ->and($productsReceipt->payee_name)->toBe($this->store->name)
        ->and($productsReceipt->reference)->toBe('MP240101A')
        ->and($productsReceipt->lines)->toHaveCount(1);

    // A loja prepara só depois de confirmar.
    app(OrderTransitionService::class)->transition($order, OrderStatus::Accepted, OrderActor::Partner, $this->staff, null, ['estimated_prep_minutes' => 15]);
    $order->refresh()->forceFill(['commission_bps' => 1000, 'commission_minor' => 7000, 'store_amount_minor' => 63000, 'courier_amount_minor' => 1000])->save();

    // O cliente já não cancela sozinho depois de a loja confirmar.
    $this->postJson("/api/v1/orders/{$order->id}/cancel", ['reason' => 'Mudei de ideias'])->assertStatus(409)->assertJsonPath('error.code', 'cancel_after_payment');

    foreach ([OrderStatus::Preparing, OrderStatus::ReadyForPickup] as $step) {
        app(OrderTransitionService::class)->transition($order, $step, OrderActor::Partner, $this->staff);
    }

    $courier = approvedCourier();
    $delivery = Delivery::query()->where('order_id', $order->id)->firstOrFail();
    $delivery->forceFill(['courier_id' => $courier->id, 'status' => DeliveryStatus::AtDestination, 'code_encrypted' => Crypt::encryptString('4821')])->save();

    Sanctum::actingAs($courier);
    $this->getJson('/api/v1/courier/deliveries/active')
        ->assertOk()
        ->assertJsonPath('data.collect_cash_minor', $order->delivery_fee_minor)
        ->assertJsonPath('data.collect_scope', 'delivery_only');

    $this->postJson("/api/v1/courier/deliveries/{$delivery->id}/complete", ['code' => '4821'])->assertOk();

    $order->refresh();
    $deliveryReceipt = Receipt::query()->where('kind', 'delivery')->sole();

    expect($order->status)->toBe(OrderStatus::Completed)
        ->and($order->payment_status)->toBe(PaymentStatus::Paid)
        ->and($deliveryReceipt->amount_minor)->toBe($order->delivery_fee_minor)
        ->and($deliveryReceipt->payee_name)->toBe($courier->name)
        ->and($deliveryReceipt->method)->toBe('cash')
        ->and($deliveryReceipt->number)->not->toBe($productsReceipt->number)
        ->and(PaymentPart::query()->where('status', '!=', PaymentPartStatus::Confirmed->value)->count())->toBe(0)
        ->and(LedgerEntry::query()->where('order_id', $order->id)->exists())->toBeTrue();

    // O cliente vê os dois comprovativos e abre-os por endereço assinado.
    Sanctum::actingAs($this->customer);
    $list = $this->getJson("/api/v1/orders/{$order->id}/receipts")->assertOk()->assertJsonCount(2, 'data');
    $url = $list->json('data.0.print_url');

    $this->get($url)->assertOk()->assertSee($productsReceipt->number)->assertSee('Pagamento dos produtos')->assertSee('MP240101A');
    $this->get(preg_replace('/signature=[^&]+/', 'signature=falsa', $url))->assertForbidden();
});

it('never pays the store or the courier again in settlements for direct orders', function () {
    $order = Order::query()->findOrFail(directOrder($this)->json('data.id'));
    $order->forceFill(['commission_bps' => 1000, 'commission_minor' => 7000, 'store_amount_minor' => 63000, 'courier_amount_minor' => 1000])->save();
    $lastMonday = now('Africa/Maputo')->startOfWeek()->subWeek();
    $this->travelTo($lastMonday->copy()->addDay()->setHour(10));
    app(App\Services\Ledger\LedgerPostingService::class)->postOrderCompleted($order, User::factory()->create()->id);
    $this->travelBack();

    $admin = User::factory()->create();
    $monday = $lastMonday->toDateString();

    expect(fn () => app(SettlementService::class)->generate($admin, 'store', $monday))
        ->toThrow(ApiException::class, 'Não há movimentos');
});

it('refuses to edit or delete a receipt', function () {
    $order = Order::query()->findOrFail(directOrder($this)->json('data.id'));
    $this->postJson("/api/v1/orders/{$order->id}/payment-reference", ['reference' => 'MP240101B'])->assertOk();
    app(DirectPaymentService::class)->confirmProducts($this->staff, $order);

    $receipt = Receipt::query()->sole();

    expect(fn () => $receipt->update(['amount_minor' => 1]))->toThrow(LogicException::class)
        ->and(fn () => $receipt->delete())->toThrow(LogicException::class);
});

it('keeps cash orders exactly as before', function () {
    $quote = $this->postJson('/api/v1/quotes', [
        'store_id' => $this->store->id, 'address_id' => $this->address->id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
    ])->json('data.id');

    $this->postJson('/api/v1/orders', ['quote_id' => $quote, 'payment_method' => 'cash'], ['Idempotency-Key' => 'dinheiro-0001'])
        ->assertCreated()->assertJsonMissingPath('data.payment_split');

    expect(PaymentPart::query()->count())->toBe(0);
});
