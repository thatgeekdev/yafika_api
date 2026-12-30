<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderAutoCancelled;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Services\Orders\OrderExpirationService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schedule;

beforeEach(function () {
    config(['delivery.store_accept_timeout_minutes' => 10, 'delivery.payment_timeout_minutes' => 15]);
    $this->travelTo(now()->startOfMinute());
    Event::fake([OrderAutoCancelled::class]);
});

it('cancels orders the store did not answer in time, with a system history entry', function () {
    $stale = Order::factory()->create(['placed_at' => now()->subMinutes(11)]);
    $fresh = Order::factory()->create(['placed_at' => now()->subMinutes(5)]);

    $result = app(OrderExpirationService::class)->run();

    expect($result)->toBe(['store' => 1, 'payment' => 0])
        ->and($stale->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($stale->fresh()->payment_status)->toBe(PaymentStatus::Cancelled)
        ->and($fresh->fresh()->status)->toBe(OrderStatus::PendingPartner);

    $entry = OrderStatusHistory::query()->where('order_id', $stale->id)->firstOrFail();

    expect($entry->actor_type)->toBe('system')
        ->and($entry->actor_id)->toBeNull()
        ->and($entry->reason)->toBe(OrderExpirationService::STORE_TIMEOUT_REASON);

    Event::assertDispatchedTimes(OrderAutoCancelled::class, 1);
});

it('uses a simulated clock: the same order expires only after the deadline', function () {
    $order = Order::factory()->create(['placed_at' => now()]);

    $this->travel(9)->minutes();
    expect(app(OrderExpirationService::class)->run()['store'])->toBe(0);

    $this->travel(1)->minutes();
    expect(app(OrderExpirationService::class)->run()['store'])->toBe(1)
        ->and($order->fresh()->status)->toBe(OrderStatus::Cancelled);
});

it('expires unpaid orders and marks the payment as expired', function () {
    $stale = Order::factory()->withStatus(OrderStatus::AwaitingPayment)->create(['placed_at' => now()->subMinutes(20)]);
    $fresh = Order::factory()->withStatus(OrderStatus::AwaitingPayment)->create(['placed_at' => now()->subMinutes(5)]);

    expect(app(OrderExpirationService::class)->run())->toBe(['store' => 0, 'payment' => 1]);

    expect($stale->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($stale->fresh()->payment_status)->toBe(PaymentStatus::Expired)
        ->and($fresh->fresh()->status)->toBe(OrderStatus::AwaitingPayment);
});

it('never touches orders already accepted, finished or in other states', function () {
    foreach ([OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::ReadyForPickup, OrderStatus::Completed, OrderStatus::Rejected] as $status) {
        Order::factory()->withStatus($status)->create(['placed_at' => now()->subDay()]);
    }

    expect(app(OrderExpirationService::class)->run())->toBe(['store' => 0, 'payment' => 0]);
    expect(OrderStatusHistory::query()->count())->toBe(0);
});

it('does nothing when no deadline is configured', function (mixed $value) {
    config(['delivery.store_accept_timeout_minutes' => $value, 'delivery.payment_timeout_minutes' => $value]);
    $order = Order::factory()->create(['placed_at' => now()->subYear()]);

    expect(app(OrderExpirationService::class)->run())->toBe(['store' => 0, 'payment' => 0])
        ->and($order->fresh()->status)->toBe(OrderStatus::PendingPartner);
})->with([null, 0]);

it('is safe to run twice', function () {
    Order::factory()->create(['placed_at' => now()->subHour()]);

    expect(app(OrderExpirationService::class)->run()['store'])->toBe(1)
        ->and(app(OrderExpirationService::class)->run()['store'])->toBe(0)
        ->and(OrderStatusHistory::query()->count())->toBe(1);
});

it('is available as a command and scheduled every minute', function () {
    Order::factory()->create(['placed_at' => now()->subHour()]);

    $this->artisan('orders:expire')->expectsOutputToContain('1 sem resposta da loja')->assertSuccessful();

    $event = collect(Schedule::events())->first(fn ($e) => str_contains((string) $e->command, 'orders:expire'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('* * * * *');
});
