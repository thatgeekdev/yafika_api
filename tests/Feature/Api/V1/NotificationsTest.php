<?php

use App\Contracts\PushSender;
use App\Enums\DeliveryStatus;
use App\Enums\OrderActor;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PushResult;
use App\Enums\RoleName;
use App\Models\Delivery;
use App\Models\DeviceToken;
use App\Models\Order;
use App\Models\Payment;
use App\Models\StoreMember;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Delivery\DeliveryService;
use App\Services\Delivery\DispatchService;
use App\Services\Orders\OrderTransitionService;
use App\Services\Payments\PaymentSettlementService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

const PHONE_TOKEN = 'fcm-token-aaaaaaaaaaaaaaaaaaaaaaaa';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->push = app(PushSender::class);
    $this->order = Order::factory()->create(['status' => OrderStatus::PendingPartner]);
    $this->customer = $this->order->customer;
    $this->staff = User::factory()->create();
    StoreMember::factory()->create(['store_id' => $this->order->store_id, 'user_id' => $this->staff->id]);
});

describe('devices', function () {
    it('registers a token and moves it to the account that uses the phone now', function () {
        Sanctum::actingAs($this->customer);
        $this->postJson('/api/v1/me/devices', ['token' => PHONE_TOKEN, 'platform' => 'android'])->assertNoContent();

        Sanctum::actingAs($this->staff);
        $this->postJson('/api/v1/me/devices', ['token' => PHONE_TOKEN, 'platform' => 'android'])->assertNoContent();

        expect(DeviceToken::query()->count())->toBe(1)
            ->and(DeviceToken::query()->value('user_id'))->toBe($this->staff->id);
    });

    it('validates the platform and the token', function () {
        Sanctum::actingAs($this->customer);

        $this->postJson('/api/v1/me/devices', ['token' => PHONE_TOKEN, 'platform' => 'windows'])->assertStatus(422);
        $this->postJson('/api/v1/me/devices', ['token' => 'curto', 'platform' => 'ios'])->assertStatus(422);
    });

    it('removes only its own token', function () {
        DeviceToken::query()->create(['user_id' => $this->staff->id, 'token' => PHONE_TOKEN, 'platform' => 'ios', 'last_used_at' => now()]);

        Sanctum::actingAs($this->customer);
        $this->deleteJson('/api/v1/me/devices', ['token' => PHONE_TOKEN])->assertNoContent();
        expect(DeviceToken::query()->count())->toBe(1);

        Sanctum::actingAs($this->staff);
        $this->deleteJson('/api/v1/me/devices', ['token' => PHONE_TOKEN])->assertNoContent();
        expect(DeviceToken::query()->count())->toBe(0);
    });

    it('drops the device token on logout and on logout-all', function () {
        $user = User::factory()->create();
        $token = $user->createToken('app')->plainTextToken;
        DeviceToken::query()->create(['user_id' => $user->id, 'token' => PHONE_TOKEN, 'platform' => 'android', 'last_used_at' => now()]);
        DeviceToken::query()->create(['user_id' => $user->id, 'token' => PHONE_TOKEN.'2', 'platform' => 'android', 'last_used_at' => now()]);

        $this->withToken($token)->postJson('/api/v1/auth/logout', ['device_token' => PHONE_TOKEN])->assertNoContent();
        expect(DeviceToken::query()->pluck('token')->all())->toBe([PHONE_TOKEN.'2']);

        $again = $user->createToken('app')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($again)->postJson('/api/v1/auth/logout-all')->assertNoContent();
        expect(DeviceToken::query()->count())->toBe(0);
    });
});

describe('events', function () {
    it('tells the customer when the store accepts, with a push and no confirmation code', function () {
        DeviceToken::query()->create(['user_id' => $this->customer->id, 'token' => PHONE_TOKEN, 'platform' => 'android', 'last_used_at' => now()]);

        Sanctum::actingAs($this->staff);
        $this->postJson("/api/v1/partner/orders/{$this->order->id}/accept", ['estimated_prep_minutes' => 20])->assertOk();

        $notification = UserNotification::query()->where('user_id', $this->customer->id)->sole();

        expect($notification->type)->toBe('order_accepted')
            ->and($notification->title)->toBe('Pedido aceite')
            ->and($notification->body)->toContain($this->order->number)
            ->and($notification->data)->toBe(['order_id' => $this->order->id])
            ->and($this->push->sent())->toHaveCount(1)
            ->and($this->push->sent()[0]['token'])->toBe(PHONE_TOKEN)
            ->and($this->push->sent()[0]['data'])->toBe(['notification_id' => $notification->id, 'type' => 'order_accepted', 'order_id' => (string) $this->order->id]);
    });

    it('never puts the delivery code in a notification, even if one is passed', function () {
        $notification = app(App\Services\Notifications\NotificationService::class)
            ->notifyUser($this->customer->id, App\Enums\NotificationType::OrderPickedUp, ['number' => 'YF-1'], ['order_id' => 5, 'code' => '1234', 'delivery_code' => '1234']);

        expect($notification->data)->toBe(['order_id' => 5]);
    });

    it('alerts the store team when an order arrives for them', function () {
        $order = Order::factory()->create(['status' => OrderStatus::AwaitingPayment, 'store_id' => $this->order->store_id, 'payment_method' => PaymentMethod::Mpesa]);

        app(OrderTransitionService::class)->transition($order, OrderStatus::PendingPartner, OrderActor::System);

        $alert = UserNotification::query()->where('user_id', $this->staff->id)->sole();
        expect($alert->type)->toBe('store_new_order')->and($alert->body)->toContain($order->number);
    });

    it('tells the customer about rejection and cancellation by others, but not about his own cancellation', function () {
        Sanctum::actingAs($this->staff);
        $this->postJson("/api/v1/partner/orders/{$this->order->id}/reject", ['reason' => 'Sem stock'])->assertOk();
        expect(UserNotification::query()->where('user_id', $this->customer->id)->pluck('type')->all())->toBe(['order_rejected']);

        $mine = Order::factory()->create(['status' => OrderStatus::PendingPartner, 'user_id' => $this->customer->id]);
        Sanctum::actingAs($this->customer);
        $this->postJson("/api/v1/orders/{$mine->id}/cancel", ['reason' => 'Enganei-me'])->assertOk();

        expect(UserNotification::query()->where('user_id', $this->customer->id)->count())->toBe(1);
    });

    it('tells the customer when the order leaves the store', function () {
        $courier = approvedCourier();
        $delivery = Delivery::factory()->assignedTo($courier)->create(['order_id' => $this->order->id, 'status' => DeliveryStatus::AtStore]);

        app(DeliveryService::class)->transition($delivery, DeliveryStatus::PickedUp);

        expect(UserNotification::query()->where('user_id', $this->customer->id)->sole()->type)->toBe('order_picked_up');
    });

    it('tells the customer when the payment fails but not when he cancels it', function () {
        $order = Order::factory()->create(['status' => OrderStatus::AwaitingPayment, 'payment_method' => PaymentMethod::Mpesa, 'payment_status' => PaymentStatus::Pending]);
        $failing = Payment::factory()->create(['order_id' => $order->id, 'method' => PaymentMethod::Mpesa, 'amount_minor' => $order->total_minor, 'currency' => $order->currency, 'status' => PaymentAttemptStatus::Pending]);

        app(PaymentSettlementService::class)->apply($failing->id, PaymentAttemptStatus::Failed, null, null, 'insufficient_funds');

        expect(UserNotification::query()->where('user_id', $order->user_id)->sole()->type)->toBe('payment_failed');

        $other = Order::factory()->create(['status' => OrderStatus::AwaitingPayment, 'payment_method' => PaymentMethod::Mpesa, 'payment_status' => PaymentStatus::Pending]);
        $cancelled = Payment::factory()->create(['order_id' => $other->id, 'method' => PaymentMethod::Mpesa, 'amount_minor' => $other->total_minor, 'currency' => $other->currency, 'status' => PaymentAttemptStatus::Pending]);
        app(PaymentSettlementService::class)->apply($cancelled->id, PaymentAttemptStatus::Cancelled);

        expect(UserNotification::query()->where('user_id', $other->user_id)->count())->toBe(0);
    });

    it('tells the courier about an offer, without address or phone', function () {
        $operator = User::factory()->create()->assignRole(RoleName::Operador->value);
        $courier = approvedCourier();
        App\Models\CourierPresence::query()->create(['user_id' => $courier->id, 'is_online' => true, 'online_since' => now(), 'located_at' => now(), 'latitude' => -19.84, 'longitude' => 34.84]);
        $delivery = Delivery::factory()->create();

        app(DispatchService::class)->offer($operator, $delivery, $courier);

        $n = UserNotification::query()->where('user_id', $courier->id)->sole();
        expect($n->type)->toBe('offer_received')->and($n->body)->toContain('60')
            ->and(json_encode($n->toArray()))->not->toContain('reference_point');
    });

    it('removes a token the provider says no longer exists', function () {
        DeviceToken::query()->create(['user_id' => $this->customer->id, 'token' => PHONE_TOKEN, 'platform' => 'android', 'last_used_at' => now()]);
        DeviceToken::query()->create(['user_id' => $this->customer->id, 'token' => PHONE_TOKEN.'2', 'platform' => 'ios', 'last_used_at' => now()]);
        $this->push->willReturn(PHONE_TOKEN, PushResult::InvalidToken);

        Sanctum::actingAs($this->staff);
        $this->postJson("/api/v1/partner/orders/{$this->order->id}/accept", ['estimated_prep_minutes' => 20])->assertOk();

        expect(DeviceToken::query()->pluck('token')->all())->toBe([PHONE_TOKEN.'2'])
            ->and($this->push->sent())->toHaveCount(1);
    });
});

describe('central', function () {
    function makeNotification(User $user, ?string $readAt = null, string $createdAt = 'now'): UserNotification
    {
        return UserNotification::query()->create([
            'user_id' => $user->id, 'type' => 'order_accepted', 'title' => 'Pedido aceite', 'body' => 'Corpo',
            'data' => ['order_id' => 1], 'read_at' => $readAt, 'created_at' => $createdAt,
        ]);
    }

    it('lists the newest first with the unread count and a paginator', function () {
        $old = makeNotification($this->customer, null, '2026-12-14 10:00:00');
        $new = makeNotification($this->customer, null, '2026-12-15 10:00:00');
        makeNotification($this->customer, '2026-12-15 11:00:00', '2026-12-13 10:00:00');
        makeNotification($this->staff);

        Sanctum::actingAs($this->customer);
        $response = $this->getJson('/api/v1/me/notifications?per_page=2')->assertOk();

        expect($response->json('data.0.id'))->toBe($new->id)
            ->and($response->json('data.1.id'))->toBe($old->id)
            ->and($response->json('meta.total'))->toBe(3)
            ->and($response->json('meta.unread_count'))->toBe(2);

        $this->getJson('/api/v1/me/notifications?unread=1')->assertJsonCount(2, 'data');
    });

    it('marks one or all as read, and never someone else\'s', function () {
        $mine = makeNotification($this->customer);
        makeNotification($this->customer);
        $theirs = makeNotification($this->staff);

        Sanctum::actingAs($this->customer);
        $this->postJson("/api/v1/me/notifications/{$mine->id}/read")->assertOk()->assertJsonPath('data.id', $mine->id);
        $this->postJson("/api/v1/me/notifications/{$theirs->id}/read")->assertNotFound();
        $this->getJson('/api/v1/me/notifications')->assertJsonPath('meta.unread_count', 1);

        $this->postJson('/api/v1/me/notifications/read-all')->assertOk()->assertJsonPath('data.marked', 1);
        $this->getJson('/api/v1/me/notifications')->assertJsonPath('meta.unread_count', 0);
        expect($theirs->fresh()->read_at)->toBeNull();
    });

    it('requires authentication', function () {
        $this->getJson('/api/v1/me/notifications')->assertUnauthorized();
        $this->postJson('/api/v1/me/devices', [])->assertUnauthorized();
    });
});
