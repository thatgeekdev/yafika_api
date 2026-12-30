<?php

use App\Enums\OrderStatus;
use App\Models\Address;
use App\Models\City;
use App\Models\DeliveryPricingRule;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Order;
use App\Models\Product;
use App\Models\ServiceZone;
use App\Models\Store;
use App\Models\StoreHour;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $city = City::factory()->active()->create();
    ServiceZone::factory()->create(['city_id' => $city->id]);

    $this->store = Store::factory()->create(['city_id' => $city->id, 'latitude' => -19.83, 'longitude' => 34.85]);
    foreach (range(1, 7) as $day) {
        StoreHour::factory()->create(['store_id' => $this->store->id, 'day_of_week' => $day, 'opens_at' => '00:00:00', 'closes_at' => '23:59:00']);
    }

    DeliveryPricingRule::factory()->published()->create();

    $this->user = User::factory()->create();
    $this->address = Address::factory()->for($this->user)->create(['latitude' => -19.85, 'longitude' => 34.85]);
    $this->product = Product::factory()->create(['store_id' => $this->store->id, 'name' => 'Frango grelhado', 'price_minor' => 35000]);

    Sanctum::actingAs($this->user);
});

function newQuote(object $test, int $quantity = 2): string
{
    return $test->postJson('/api/v1/quotes', [
        'store_id' => $test->store->id,
        'address_id' => $test->address->id,
        'items' => [['product_id' => $test->product->id, 'quantity' => $quantity]],
    ])->assertCreated()->json('data.id');
}

/**
 * @return array<string, mixed>
 */
function orderBody(string $quoteId, array $overrides = []): array
{
    return array_merge(['quote_id' => $quoteId, 'payment_method' => 'cash'], $overrides);
}

function placeOrder(object $test, array $body, string $key = 'chave-teste-0001'): Illuminate\Testing\TestResponse
{
    return $test->postJson('/api/v1/orders', $body, ['Idempotency-Key' => $key]);
}

it('creates an order from a valid quote, copying prices and the address', function () {
    $quoteId = newQuote($this);
    $quote = $this->getJson("/api/v1/quotes/{$quoteId}")->json('data');

    $response = placeOrder($this, orderBody($quoteId, ['notes' => '  Sem picante  ']))
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending_partner')
        ->assertJsonPath('data.payment_status', 'pending')
        ->assertJsonPath('data.payment_method', 'cash')
        ->assertJsonPath('data.items_subtotal_minor', $quote['items_subtotal_minor'])
        ->assertJsonPath('data.delivery_fee_minor', $quote['delivery']['fee_minor'])
        ->assertJsonPath('data.total_minor', $quote['total_minor'])
        ->assertJsonPath('data.items.0.name', 'Frango grelhado')
        ->assertJsonPath('data.items.0.line_total_minor', 70000)
        ->assertJsonPath('data.destination.reference_point', $this->address->reference_point)
        ->assertJsonPath('data.notes', 'Sem picante')
        ->assertJsonPath('data.timeline.0.status', 'pending_partner')
        ->assertJsonPath('data.timeline.0.by', 'customer');

    expect($response->json('data.number'))->toMatch('/^YF-\d{6}$/');

    $order = Order::query()->firstOrFail();
    expect($order->user_id)->toBe($this->user->id)
        ->and($order->status)->toBe(OrderStatus::PendingPartner)
        ->and($order->total_minor)->toBe($order->items_subtotal_minor + $order->delivery_fee_minor)
        ->and($order->courier_amount_minor)->toBeGreaterThan(0)
        ->and($order->history)->toHaveCount(1);
});

it('records a pending cash payment for the full total', function () {
    placeOrder($this, orderBody(newQuote($this)))->assertCreated();

    $payment = App\Models\Payment::query()->firstOrFail();

    expect($payment->provider)->toBe('cash')
        ->and($payment->method->value)->toBe('cash')
        ->and($payment->status->value)->toBe('pending')
        ->and($payment->amount_minor)->toBe(Order::query()->firstOrFail()->total_minor);
});

it('puts an electronic payment order on hold until it is paid', function () {
    config(['payments.mpesa.driver' => 'fake']);

    placeOrder($this, orderBody(newQuote($this), ['payment_method' => 'mpesa']))
        ->assertCreated()
        ->assertJsonPath('data.status', 'awaiting_payment')
        ->assertJsonPath('data.payment_status', 'pending')
        ->assertJsonPath('data.timeline.0.status', 'awaiting_payment');

    expect(App\Models\Payment::query()->count())->toBe(0);
});

it('never exposes the commission or the courier amount', function () {
    $json = placeOrder($this, orderBody(newQuote($this)))->assertCreated()->getContent();

    expect($json)->not->toContain('commission')->not->toContain('courier_amount')->not->toContain('request_hash')->not->toContain('idempotency');
});

it('copies the partner commission when it is set and leaves it empty when it is not', function () {
    $this->store->partner->update(['commission_bps' => 1250]);
    placeOrder($this, orderBody(newQuote($this)), 'chave-com-comissao')->assertCreated();

    $with = Order::query()->latest('id')->firstOrFail();
    // 12,50 % de 70 000 = 8 750.
    expect($with->commission_bps)->toBe(1250)
        ->and($with->commission_minor)->toBe(8750)
        ->and($with->store_amount_minor)->toBe(61250);

    $this->store->partner->update(['commission_bps' => null]);
    placeOrder($this, orderBody(newQuote($this)), 'chave-sem-comissao')->assertCreated();

    $without = Order::query()->latest('id')->firstOrFail();
    expect($without->commission_bps)->toBeNull()->and($without->commission_minor)->toBeNull()->and($without->store_amount_minor)->toBeNull();

    // Mudar a comissão depois não altera pedidos antigos.
    $this->store->partner->update(['commission_bps' => 3000]);
    expect($with->fresh()->commission_bps)->toBe(1250);
});

it('uses the quote price even if the product price changes afterwards', function () {
    $quoteId = newQuote($this);
    $this->product->update(['price_minor' => 99999]);

    placeOrder($this, orderBody($quoteId))->assertCreated()->assertJsonPath('data.items.0.unit_price_minor', 35000);
});

it('ignores prices and totals sent by the app', function () {
    placeOrder($this, orderBody(newQuote($this), ['total_minor' => 1, 'delivery_fee_minor' => 0, 'items' => [['price_minor' => 1]]]))
        ->assertCreated()
        ->assertJsonPath('data.items.0.unit_price_minor', 35000);
});

it('returns the same order when the same request is repeated', function () {
    $quoteId = newQuote($this);

    $first = placeOrder($this, orderBody($quoteId))->assertCreated();
    $second = placeOrder($this, orderBody($quoteId))
        ->assertOk()
        ->assertHeader('Idempotent-Replayed', 'true');

    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and(Order::query()->count())->toBe(1)
        ->and(Order::query()->firstOrFail()->history)->toHaveCount(1);
});

it('refuses to reuse a key for a different order', function () {
    placeOrder($this, orderBody(newQuote($this)))->assertCreated();

    placeOrder($this, orderBody(newQuote($this)))
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'idempotency_key_reused');

    expect(Order::query()->count())->toBe(1);
});

it('requires a valid Idempotency-Key header', function (?string $key) {
    $headers = $key === null ? [] : ['Idempotency-Key' => $key];

    $this->postJson('/api/v1/orders', orderBody(newQuote($this)), $headers)
        ->assertStatus(400)
        ->assertJsonPath('error.code', 'idempotency_key_required');

    expect(Order::query()->count())->toBe(0);
})->with([null, 'curta', 'tem espaços e é inválida', str_repeat('a', 81)]);

it('lets two customers use the same key', function () {
    $quoteId = newQuote($this);
    placeOrder($this, orderBody($quoteId), 'mesma-chave-1234')->assertCreated();

    $other = User::factory()->create();
    $otherAddress = Address::factory()->for($other)->create(['latitude' => -19.85, 'longitude' => 34.85]);
    Sanctum::actingAs($other);

    $otherQuote = $this->postJson('/api/v1/quotes', [
        'store_id' => $this->store->id, 'address_id' => $otherAddress->id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
    ])->assertCreated()->json('data.id');

    placeOrder($this, orderBody($otherQuote), 'mesma-chave-1234')->assertCreated();

    expect(Order::query()->count())->toBe(2);
});

it('refuses an expired quote with 410', function () {
    $quoteId = newQuote($this);

    $this->travel(11)->minutes();

    placeOrder($this, orderBody($quoteId))
        ->assertStatus(410)
        ->assertJsonPath('error.code', 'quote_expired');

    expect(Order::query()->count())->toBe(0);
});

it('refuses a quote that already became an order, even with another key', function () {
    $quoteId = newQuote($this);
    placeOrder($this, orderBody($quoteId), 'primeira-chave-1')->assertCreated();

    placeOrder($this, orderBody($quoteId), 'segunda-chave-22')
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'quote_already_used');

    expect(Order::query()->count())->toBe(1);
});

it('answers 404 for another customer\'s quote and for unknown ones', function () {
    $quoteId = newQuote($this);
    Sanctum::actingAs(User::factory()->create());

    placeOrder($this, orderBody($quoteId))->assertNotFound();
    placeOrder($this, orderBody('01ARZ3NDEKTSV4RRFFQ69G5FAV'))->assertNotFound();
});

it('revalidates the store, the zone and the products after the quote', function () {
    $quoteId = newQuote($this);

    $this->store->update(['is_paused' => true]);
    placeOrder($this, orderBody($quoteId), 'chave-loja-pausa')->assertStatus(409)->assertJsonPath('error.code', 'store_paused');

    $this->store->update(['is_paused' => false]);
    $this->product->update(['is_available' => false]);
    placeOrder($this, orderBody($quoteId), 'chave-esgotado-1')->assertStatus(409)->assertJsonPath('error.code', 'product_unavailable');

    $this->product->update(['is_available' => true]);
    ServiceZone::query()->update(['is_active' => false]);
    placeOrder($this, orderBody($quoteId), 'chave-fora-zona1')->assertStatus(409)->assertJsonPath('error.code', 'outside_zone');

    ServiceZone::query()->update(['is_active' => true]);
    StoreHour::query()->where('store_id', $this->store->id)->delete();
    placeOrder($this, orderBody($quoteId), 'chave-loja-fecha1')->assertStatus(409)->assertJsonPath('error.code', 'store_closed');

    expect(Order::query()->count())->toBe(0);

    // Nada disto gastou a cotação: com tudo normal volta a passar.
    StoreHour::factory()->create(['store_id' => $this->store->id, 'day_of_week' => now('Africa/Maputo')->dayOfWeekIso, 'opens_at' => '00:00:00', 'closes_at' => '23:59:00']);
    placeOrder($this, orderBody($quoteId), 'chave-tudo-normal')->assertCreated();
});

it('refuses a sold-out option after the quote', function () {
    $group = OptionGroup::factory()->create(['product_id' => $this->product->id, 'min_select' => 1, 'max_select' => 1]);
    $option = Option::factory()->create(['option_group_id' => $group->id, 'price_delta_minor' => 1000]);

    $quoteId = $this->postJson('/api/v1/quotes', [
        'store_id' => $this->store->id, 'address_id' => $this->address->id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'option_ids' => [$option->id]]],
    ])->assertCreated()->json('data.id');

    $option->update(['is_available' => false]);

    placeOrder($this, orderBody($quoteId))->assertStatus(409)->assertJsonPath('error.code', 'option_unavailable');
});

it('does not accept electronic payment before the provider exists', function () {
    placeOrder($this, orderBody(newQuote($this), ['payment_method' => 'mpesa']))
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'payment_method_unavailable');

    placeOrder($this, orderBody(newQuote($this), ['payment_method' => 'bitcoin']), 'chave-metodo-xx')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('payment_method', 'error.details.fields');
});

it('validates the body', function (array $body, string $field) {
    placeOrder($this, $body)->assertUnprocessable()->assertJsonValidationErrors($field, 'error.details.fields');
})->with([
    'sem cotação' => [['payment_method' => 'cash'], 'quote_id'],
    'cotação inválida' => [['quote_id' => 'abc', 'payment_method' => 'cash'], 'quote_id'],
    'sem método' => [['quote_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'], 'payment_method'],
    'notas enormes' => [['quote_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'payment_method' => 'cash', 'notes' => str_repeat('x', 301)], 'notes'],
]);
