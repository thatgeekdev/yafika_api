<?php

use App\Enums\OrderActor;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Policies\OrderPolicy;
use App\Services\Orders\OrderTransitionService;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->order = Order::factory()->create();
    $this->user = $this->order->customer;
    Sanctum::actingAs($this->user);
});

describe('listing and detail', function () {
    it('lists only my orders, newest first, with pagination meta', function () {
        $newer = Order::factory()->create(['user_id' => $this->user->id, 'delivery_quote_id' => App\Models\DeliveryQuote::factory()->create(['user_id' => $this->user->id])->id]);
        Order::factory()->create(); // de outro cliente

        $this->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.1.id', $this->order->id)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.page', 1);
    });

    it('paginates', function () {
        foreach (range(1, 4) as $i) {
            Order::factory()->create(['user_id' => $this->user->id, 'delivery_quote_id' => App\Models\DeliveryQuote::factory()->create(['user_id' => $this->user->id])->id]);
        }

        $this->getJson('/api/v1/orders?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.page', 2);

        $this->getJson('/api/v1/orders?per_page=500')->assertUnprocessable();
    });

    it('filters active and finished orders', function () {
        $done = Order::factory()->withStatus(OrderStatus::Completed)->create(['user_id' => $this->user->id, 'delivery_quote_id' => App\Models\DeliveryQuote::factory()->create(['user_id' => $this->user->id])->id]);

        $this->getJson('/api/v1/orders?active=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->order->id);
        $this->getJson('/api/v1/orders?active=0')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $done->id);
    });

    it('shows the three states, the items and the timeline', function () {
        OrderItem::query()->create([
            'order_id' => $this->order->id, 'product_id' => null, 'name' => 'Frango grelhado', 'quantity' => 2,
            'base_price_minor' => 35000, 'options' => [], 'unit_price_minor' => 35000, 'line_total_minor' => 70000,
        ]);
        OrderStatusHistory::query()->create([
            'order_id' => $this->order->id, 'from_status' => null, 'to_status' => OrderStatus::PendingPartner,
            'actor_type' => 'customer', 'actor_id' => $this->user->id, 'created_at' => now(),
        ]);

        $this->getJson("/api/v1/orders/{$this->order->id}")
            ->assertOk()
            ->assertJsonPath('data.number', $this->order->number)
            ->assertJsonPath('data.status', 'pending_partner')
            ->assertJsonPath('data.payment_status', 'pending')
            ->assertJsonPath('data.items.0.name', 'Frango grelhado')
            ->assertJsonPath('data.timeline.0.status', 'pending_partner')
            ->assertJsonPath('data.store.id', $this->order->store_id);
    });

    it('answers 404 for another customer\'s order, the same as for a missing one', function () {
        $foreign = Order::factory()->create();

        $a = $this->getJson("/api/v1/orders/{$foreign->id}")->assertNotFound()->json('error.code');
        $b = $this->getJson('/api/v1/orders/999999')->assertNotFound()->json('error.code');

        expect($a)->toBe($b);
    });
});

describe('order policy', function () {
    it('only the owner can view or cancel', function () {
        $stranger = User::factory()->create();
        $policy = new OrderPolicy;

        expect($policy->view($this->user, $this->order))->toBeTrue()
            ->and($policy->cancel($this->user, $this->order))->toBeTrue()
            ->and($policy->view($stranger, $this->order))->toBeFalse()
            ->and($policy->cancel($stranger, $this->order))->toBeFalse();
    });
});

describe('cancellation by the customer', function () {
    it('cancels before the store accepts, with a reason, and records it', function () {
        $this->postJson("/api/v1/orders/{$this->order->id}/cancel", ['reason' => 'Pedi o produto errado'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.payment_status', 'cancelled')
            ->assertJsonPath('data.timeline.0.status', 'cancelled')
            ->assertJsonPath('data.timeline.0.by', 'customer')
            ->assertJsonPath('data.timeline.0.reason', 'Pedi o produto errado');

        expect($this->order->fresh()->status)->toBe(OrderStatus::Cancelled)
            ->and($this->order->fresh()->cancelled_at)->not->toBeNull();
    });

    it('requires a reason', function (array $body) {
        $this->postJson("/api/v1/orders/{$this->order->id}/cancel", $body)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason', 'error.details.fields');

        expect($this->order->fresh()->status)->toBe(OrderStatus::PendingPartner);
    })->with([[[]], [['reason' => '']], [['reason' => 'a']], [['reason' => str_repeat('x', 301)]]]);

    it('refuses once the store has accepted (409)', function (OrderStatus $status) {
        $this->order->update(['status' => $status]);

        $this->postJson("/api/v1/orders/{$this->order->id}/cancel", ['reason' => 'Demora muito'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'invalid_order_transition');

        expect($this->order->fresh()->status)->toBe($status);
    })->with([
        OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::ReadyForPickup,
        OrderStatus::Completed, OrderStatus::Rejected, OrderStatus::Cancelled,
    ]);

    it('lets the customer cancel an order still waiting for payment', function () {
        $this->order->update(['status' => OrderStatus::AwaitingPayment]);

        $this->postJson("/api/v1/orders/{$this->order->id}/cancel", ['reason' => 'Mudei de ideias'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
    });

    it('does not let another customer cancel the order', function () {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/v1/orders/{$this->order->id}/cancel", ['reason' => 'Não é meu'])->assertNotFound();

        expect($this->order->fresh()->status)->toBe(OrderStatus::PendingPartner);
    });

    it('cancelling twice is refused the second time', function () {
        $this->postJson("/api/v1/orders/{$this->order->id}/cancel", ['reason' => 'Primeira vez'])->assertOk();
        $this->postJson("/api/v1/orders/{$this->order->id}/cancel", ['reason' => 'Segunda vez'])->assertStatus(409);

        expect(OrderStatusHistory::query()->where('order_id', $this->order->id)->count())->toBe(1);
    });

    it('leaves a paid order\'s payment status for the refund flow', function () {
        $this->order->update(['payment_status' => PaymentStatus::Paid]);

        app(OrderTransitionService::class)->transition($this->order, OrderStatus::Cancelled, OrderActor::Customer, $this->user, 'Mudei de ideias');

        expect($this->order->fresh()->payment_status)->toBe(PaymentStatus::Paid);
    });
});
