<?php

use App\Models\Address;
use App\Models\City;
use App\Models\DeliveryPricingRule;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\ServiceZone;
use App\Models\Store;
use App\Models\StoreHour;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/**
 * Tarifa de teste: base 100, 20/km, ×1,30, mínimo 150, máximo 500 (valores só para testes).
 */
beforeEach(function () {
    $this->city = City::factory()->active()->create();
    ServiceZone::factory()->create(['city_id' => $this->city->id]);

    $this->store = Store::factory()->create(['city_id' => $this->city->id, 'latitude' => -19.83, 'longitude' => 34.85]);
    foreach (range(1, 7) as $day) {
        StoreHour::factory()->create(['store_id' => $this->store->id, 'day_of_week' => $day, 'opens_at' => '00:00:00', 'closes_at' => '23:59:00']);
    }

    DeliveryPricingRule::factory()->published()->create();

    $this->user = User::factory()->create();
    // ≈ 2 224 m a sul da loja.
    $this->address = Address::factory()->for($this->user)->create(['latitude' => -19.85, 'longitude' => 34.85]);
    $this->product = Product::factory()->create(['store_id' => $this->store->id, 'name' => 'Frango grelhado', 'price_minor' => 35000]);

    Sanctum::actingAs($this->user);
});

/**
 * @return array<string, mixed>
 */
function quoteBody(object $test, ?array $items = null, array $overrides = []): array
{
    return array_merge([
        'store_id' => $test->store->id,
        'address_id' => $test->address->id,
        'items' => $items ?? [['product_id' => $test->product->id, 'quantity' => 2]],
    ], $overrides);
}

it('creates a quote with server-side prices, delivery fee and total', function () {
    $response = $this->postJson('/api/v1/quotes', quoteBody($this))
        ->assertCreated()
        ->assertJsonPath('data.currency', 'MZN')
        ->assertJsonPath('data.items.0.unit_price_minor', 35000)
        ->assertJsonPath('data.items.0.line_total_minor', 70000)
        ->assertJsonPath('data.items_subtotal_minor', 70000)
        ->assertJsonPath('data.is_expired', false);

    // 2 224 m × 1,30 ≈ 2 891 m → ×20/km ≈ 5 782 + 10 000 base = 15 782 (acima do mínimo, abaixo do máximo).
    $fee = $response->json('data.delivery.fee_minor');
    expect($fee)->toBeBetween(15700, 15900)
        ->and($response->json('data.total_minor'))->toBe(70000 + $fee)
        ->and($response->json('data.delivery.lines.0.code'))->toBe('base_fee')
        ->and($response->json('data.delivery.distance_m'))->toBeBetween(2200, 2250);
});

it('never exposes the courier or platform split to the customer', function () {
    $json = $this->postJson('/api/v1/quotes', quoteBody($this))->assertCreated()->getContent();

    expect($json)->not->toContain('courier_earning')->not->toContain('platform_minor');
});

it('ignores prices and totals sent by the app', function () {
    $this->postJson('/api/v1/quotes', quoteBody($this, [[
        'product_id' => $this->product->id, 'quantity' => 1, 'price_minor' => 1, 'unit_price_minor' => 1,
    ]], ['total_minor' => 1, 'delivery_fee_minor' => 0]))
        ->assertCreated()
        ->assertJsonPath('data.items.0.unit_price_minor', 35000);
});

it('adds option surcharges to the unit price and copies option names', function () {
    $group = OptionGroup::factory()->create(['product_id' => $this->product->id, 'name' => 'Molho', 'min_select' => 1, 'max_select' => 1]);
    $piri = Option::factory()->create(['option_group_id' => $group->id, 'name' => 'Piri-piri', 'price_delta_minor' => 2500]);

    $this->postJson('/api/v1/quotes', quoteBody($this, [['product_id' => $this->product->id, 'quantity' => 2, 'option_ids' => [$piri->id]]]))
        ->assertCreated()
        ->assertJsonPath('data.items.0.unit_price_minor', 37500)
        ->assertJsonPath('data.items.0.line_total_minor', 75000)
        ->assertJsonPath('data.items.0.options.0.name', 'Piri-piri');
});

it('keeps the quote unchanged when the product price changes afterwards', function () {
    $id = $this->postJson('/api/v1/quotes', quoteBody($this))->assertCreated()->json('data.id');

    $this->product->update(['price_minor' => 99999]);

    $this->getJson("/api/v1/quotes/{$id}")
        ->assertOk()
        ->assertJsonPath('data.items.0.unit_price_minor', 35000);
});

it('expires after 10 minutes', function () {
    $id = $this->postJson('/api/v1/quotes', quoteBody($this))->assertCreated()->json('data.id');

    $this->travel(9)->minutes();
    $this->getJson("/api/v1/quotes/{$id}")->assertJsonPath('data.is_expired', false);

    $this->travel(2)->minutes();
    $this->getJson("/api/v1/quotes/{$id}")->assertJsonPath('data.is_expired', true);
});

it('refuses when the store is closed', function () {
    StoreHour::query()->where('store_id', $this->store->id)->delete();

    $this->postJson('/api/v1/quotes', quoteBody($this))
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'store_closed');
});

it('refuses when the store paused orders', function () {
    $this->store->update(['is_paused' => true]);

    $this->postJson('/api/v1/quotes', quoteBody($this))->assertStatus(409)->assertJsonPath('error.code', 'store_paused');
});

it('answers 404 for a store that is not visible', function () {
    $this->store->update(['is_published' => false]);

    $this->postJson('/api/v1/quotes', quoteBody($this))->assertNotFound();
});

it('refuses a sold-out product and a sold-out option', function () {
    $this->product->update(['is_available' => false]);

    $this->postJson('/api/v1/quotes', quoteBody($this))
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'product_unavailable')
        ->assertJsonPath('error.details.product_id', $this->product->id);

    $this->product->update(['is_available' => true]);
    $group = OptionGroup::factory()->create(['product_id' => $this->product->id]);
    $option = Option::factory()->create(['option_group_id' => $group->id, 'is_available' => false]);

    $this->postJson('/api/v1/quotes', quoteBody($this, [['product_id' => $this->product->id, 'quantity' => 1, 'option_ids' => [$option->id]]]))
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'option_unavailable');
});

it('refuses products of another store, deleted products and unknown ones', function () {
    $foreign = Product::factory()->create();
    $deleted = Product::factory()->create(['store_id' => $this->store->id]);
    $deleted->delete();

    foreach ([$foreign->id, $deleted->id, 999999] as $id) {
        $this->postJson('/api/v1/quotes', quoteBody($this, [['product_id' => $id, 'quantity' => 1]]))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_item');
    }
});

it('enforces option groups: required, maximum and foreign options', function () {
    $group = OptionGroup::factory()->create(['product_id' => $this->product->id, 'name' => 'Molho', 'min_select' => 1, 'max_select' => 1]);
    $one = Option::factory()->create(['option_group_id' => $group->id]);
    $two = Option::factory()->create(['option_group_id' => $group->id]);
    $foreign = Option::factory()->create();
    $line = fn (array $ids) => [['product_id' => $this->product->id, 'quantity' => 1, 'option_ids' => $ids]];

    $this->postJson('/api/v1/quotes', quoteBody($this, $line([])))
        ->assertUnprocessable()->assertJsonPath('error.code', 'invalid_option_selection');
    $this->postJson('/api/v1/quotes', quoteBody($this, $line([$one->id, $two->id])))
        ->assertUnprocessable()->assertJsonPath('error.code', 'invalid_option_selection');
    $this->postJson('/api/v1/quotes', quoteBody($this, $line([$foreign->id])))
        ->assertUnprocessable()->assertJsonPath('error.code', 'invalid_option');
    $this->postJson('/api/v1/quotes', quoteBody($this, $line([$one->id])))->assertCreated();
});

it('refuses addresses outside the service zone', function () {
    $far = Address::factory()->for($this->user)->create(['latitude' => -19.95, 'longitude' => 34.85]);

    $this->postJson('/api/v1/quotes', quoteBody($this, null, ['address_id' => $far->id]))
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'outside_zone');
});

it('refuses addresses beyond the store radius', function () {
    $this->store->update(['max_delivery_radius_m' => 1000]);

    $this->postJson('/api/v1/quotes', quoteBody($this))
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'outside_radius');
});

it('refuses another customer\'s address', function () {
    $foreign = Address::factory()->create(['latitude' => -19.85, 'longitude' => 34.85]);

    $this->postJson('/api/v1/quotes', quoteBody($this, null, ['address_id' => $foreign->id]))->assertNotFound();
});

it('refuses to quote while no pricing rule has started', function () {
    $this->travelTo(now()->subYears(2));

    // Com a data recuada, a regra publicada ainda não começou.
    $this->postJson('/api/v1/quotes', quoteBody($this))
        ->assertStatus(503)
        ->assertJsonPath('error.code', 'pricing_unavailable');
});

it('validates the request body', function (array $body, string $field) {
    $this->postJson('/api/v1/quotes', $body)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonValidationErrors($field, 'error.details.fields');
})->with([
    'sem itens' => [['store_id' => 1, 'address_id' => 1, 'items' => []], 'items'],
    'sem loja' => [['address_id' => 1, 'items' => [['product_id' => 1, 'quantity' => 1]]], 'store_id'],
    'sem morada' => [['store_id' => 1, 'items' => [['product_id' => 1, 'quantity' => 1]]], 'address_id'],
    'quantidade zero' => [['store_id' => 1, 'address_id' => 1, 'items' => [['product_id' => 1, 'quantity' => 0]]], 'items.0.quantity'],
    'quantidade enorme' => [['store_id' => 1, 'address_id' => 1, 'items' => [['product_id' => 1, 'quantity' => 51]]], 'items.0.quantity'],
]);

it('shows a quote only to its owner', function () {
    $id = $this->postJson('/api/v1/quotes', quoteBody($this))->assertCreated()->json('data.id');

    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/api/v1/quotes/{$id}")->assertNotFound();
    $this->getJson('/api/v1/quotes/nao-existe')->assertNotFound();
});

it('keeps a copy of the destination when the address is deleted', function () {
    $id = $this->postJson('/api/v1/quotes', quoteBody($this))->assertCreated()->json('data.id');

    $this->address->delete();

    $this->getJson("/api/v1/quotes/{$id}")->assertOk()->assertJsonPath('data.address_id', null);
    expect(App\Models\DeliveryQuote::query()->find($id)?->destination_reference_point)->toBe($this->address->reference_point);
});
