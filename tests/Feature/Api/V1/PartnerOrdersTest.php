<?php

use App\Enums\OrderStatus;
use App\Enums\PartnerStatus;
use App\Models\DeliveryQuote;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->order = Order::factory()->create();
    $this->store = $this->order->store;
    $this->staff = User::factory()->create();
    StoreMember::factory()->create(['store_id' => $this->store->id, 'user_id' => $this->staff->id]);
    Sanctum::actingAs($this->staff);
});

function orderForStore(Store $store, OrderStatus $status = OrderStatus::PendingPartner, array $extra = []): Order
{
    return Order::factory()->withStatus($status)->create(array_merge([
        'delivery_quote_id' => DeliveryQuote::factory()->create(['store_id' => $store->id])->id,
    ], $extra));
}

describe('queue', function () {
    it('lists the active orders of my stores, oldest first, with the pending count', function () {
        $later = orderForStore($this->store, extra: ['placed_at' => now()->addMinute()]);
        orderForStore($this->store, OrderStatus::Completed);   // terminado: fora da fila
        Order::factory()->create();                              // outra loja

        $this->getJson('/api/v1/partner/orders')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $this->order->id)
            ->assertJsonPath('data.1.id', $later->id)
            ->assertJsonPath('meta.pending_count', 2);
    });

    it('filters by status and store', function () {
        $done = orderForStore($this->store, OrderStatus::Completed);

        $this->getJson('/api/v1/partner/orders?status[]=completed')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $done->id);
        $this->getJson('/api/v1/partner/orders?store_id=999999')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/partner/orders?status[]=voando')->assertUnprocessable();
    });

    it('shows what to prepare but not the customer\'s phone or address', function () {
        OrderItem::query()->create([
            'order_id' => $this->order->id, 'product_id' => null, 'name' => 'Frango grelhado', 'quantity' => 2,
            'base_price_minor' => 35000, 'options' => [['option_id' => 1, 'group' => 'Molho', 'name' => 'Piri-piri', 'price_delta_minor' => 2500]],
            'unit_price_minor' => 37500, 'line_total_minor' => 75000,
        ]);
        $this->order->customer->update(['name' => 'Maria da Silva']);

        $response = $this->getJson("/api/v1/partner/orders/{$this->order->id}")
            ->assertOk()
            ->assertJsonPath('data.customer_first_name', 'Maria')
            ->assertJsonPath('data.items.0.options.0.name', 'Piri-piri');

        $json = $response->getContent();

        expect($json)->not->toContain($this->order->customer->phone)
            ->not->toContain('reference_point')
            ->not->toContain('destination')
            ->not->toContain('latitude')
            ->not->toContain('Silva');
    });

    it('shows the store its own commission split', function () {
        $order = orderForStore($this->store, extra: ['commission_bps' => 1000, 'commission_minor' => 7000, 'store_amount_minor' => 63000]);

        $this->getJson("/api/v1/partner/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.commission_minor', 7000)
            ->assertJsonPath('data.store_amount_minor', 63000);
    });

    it('never shows orders of stores I do not belong to', function () {
        $foreign = Order::factory()->create();

        $this->getJson("/api/v1/partner/orders/{$foreign->id}")->assertNotFound();
        $this->postJson("/api/v1/partner/orders/{$foreign->id}/accept", ['estimated_prep_minutes' => 10])->assertNotFound();

        expect($foreign->fresh()->status)->toBe(OrderStatus::PendingPartner);
    });

    it('does not let a customer use the partner queue', function () {
        Sanctum::actingAs($this->order->customer);

        $this->getJson('/api/v1/partner/orders')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/partner/orders/{$this->order->id}/accept", ['estimated_prep_minutes' => 10])->assertNotFound();
    });
});

describe('actions', function () {
    it('accepts with an estimated preparation time, then prepares and marks ready', function () {
        $this->postJson("/api/v1/partner/orders/{$this->order->id}/accept", ['estimated_prep_minutes' => 25])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.estimated_prep_minutes', 25);

        $this->postJson("/api/v1/partner/orders/{$this->order->id}/preparing")->assertOk()->assertJsonPath('data.status', 'preparing');
        $this->postJson("/api/v1/partner/orders/{$this->order->id}/ready")->assertOk()->assertJsonPath('data.status', 'ready_for_pickup');

        $timeline = $this->getJson("/api/v1/partner/orders/{$this->order->id}")->json('data.timeline');

        expect(array_column($timeline, 'status'))->toBe(['accepted', 'preparing', 'ready_for_pickup'])
            ->and($timeline[0]['by'])->toBe('partner')
            ->and($timeline[0]['by_user_id'])->toBe($this->staff->id)
            ->and($timeline[0]['at'])->not->toBeNull();
    });

    it('the customer sees the change on their own order', function () {
        $this->postJson("/api/v1/partner/orders/{$this->order->id}/accept", ['estimated_prep_minutes' => 20])->assertOk();

        Sanctum::actingAs($this->order->customer);

        $this->getJson("/api/v1/orders/{$this->order->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.estimated_prep_minutes', 20);
    });

    it('requires an estimated time to accept', function (array $body) {
        $this->postJson("/api/v1/partner/orders/{$this->order->id}/accept", $body)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('estimated_prep_minutes', 'error.details.fields');
    })->with([[[]], [['estimated_prep_minutes' => 0]], [['estimated_prep_minutes' => 241]], [['estimated_prep_minutes' => 'já']]]);

    it('rejects with a reason and cancels the unpaid payment', function () {
        $this->postJson("/api/v1/partner/orders/{$this->order->id}/reject", ['reason' => 'Sem frango hoje'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.payment_status', 'cancelled')
            ->assertJsonPath('data.timeline.0.reason', 'Sem frango hoje');

        $this->postJson("/api/v1/partner/orders/{$this->order->id}/reject", [])->assertUnprocessable();
    });

    it('refuses steps out of order with 409', function () {
        $this->postJson("/api/v1/partner/orders/{$this->order->id}/ready")->assertStatus(409)->assertJsonPath('error.code', 'invalid_order_transition');
        $this->postJson("/api/v1/partner/orders/{$this->order->id}/preparing")->assertStatus(409);

        $this->postJson("/api/v1/partner/orders/{$this->order->id}/accept", ['estimated_prep_minutes' => 10])->assertOk();
        $this->postJson("/api/v1/partner/orders/{$this->order->id}/accept", ['estimated_prep_minutes' => 10])->assertStatus(409);
        $this->postJson("/api/v1/partner/orders/{$this->order->id}/reject", ['reason' => 'Já aceite'])->assertStatus(409);
    });

    it('refuses to act on an order the customer already cancelled', function () {
        $this->order->update(['status' => OrderStatus::Cancelled]);

        $this->postJson("/api/v1/partner/orders/{$this->order->id}/accept", ['estimated_prep_minutes' => 10])->assertStatus(409);
    });

    it('lets a suspended partner see orders but not act on them', function () {
        $this->store->partner->update(['status' => PartnerStatus::Suspended]);

        $this->getJson("/api/v1/partner/orders/{$this->order->id}")->assertOk();
        $this->postJson("/api/v1/partner/orders/{$this->order->id}/accept", ['estimated_prep_minutes' => 10])->assertForbidden();

        expect($this->order->fresh()->status)->toBe(OrderStatus::PendingPartner);
    });
});
