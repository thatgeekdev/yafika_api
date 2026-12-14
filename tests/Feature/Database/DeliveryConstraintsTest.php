<?php

use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function deliveryViolates(callable $fn): bool
{
    try {
        DB::transaction($fn);
    } catch (QueryException) {
        return true;
    }

    return false;
}

it('creates an unassigned delivery with no courier', function () {
    $delivery = Delivery::factory()->create()->refresh();

    expect($delivery->status)->toBe(DeliveryStatus::Unassigned)
        ->and($delivery->courier_id)->toBeNull()
        ->and($delivery->code_attempts)->toBe(0);
});

it('allows only one open delivery per order, but a new one after it ended', function () {
    $order = Order::factory()->create();
    $first = Delivery::factory()->create(['order_id' => $order->id]);

    expect(deliveryViolates(fn () => Delivery::factory()->create(['order_id' => $order->id])))->toBeTrue();

    $first->update(['status' => DeliveryStatus::Failed, 'failure_reason' => 'customer_absent']);

    expect(deliveryViolates(fn () => Delivery::factory()->create(['order_id' => $order->id])))->toBeFalse();
});

it('allows a courier only one active delivery', function () {
    $courier = User::factory()->create();
    Delivery::factory()->assignedTo($courier)->create();

    expect(deliveryViolates(fn () => Delivery::factory()->assignedTo($courier)->create()))->toBeTrue();

    // Finished deliveries do not count.
    expect(deliveryViolates(fn () => Delivery::factory()->create([
        'courier_id' => $courier->id, 'status' => DeliveryStatus::Delivered, 'delivered_at' => now(),
    ])))->toBeFalse();
});

it('requires a courier once the delivery is assigned', function () {
    expect(deliveryViolates(fn () => Delivery::factory()->create(['status' => DeliveryStatus::Assigned])))->toBeTrue()
        ->and(deliveryViolates(fn () => Delivery::factory()->create(['status' => DeliveryStatus::Delivered])))->toBeTrue();
});

it('requires a reason when a delivery failed, from the allowed list', function () {
    expect(deliveryViolates(fn () => Delivery::factory()->create(['status' => DeliveryStatus::Failed])))->toBeTrue()
        ->and(deliveryViolates(fn () => DB::table('deliveries')->insert([
            'order_id' => Order::factory()->create()->id, 'status' => 'failed', 'failure_reason' => 'porque sim',
            'created_at' => now(), 'updated_at' => now(),
        ])))->toBeTrue();
});

it('rejects an unknown status and more than five code attempts', function () {
    expect(deliveryViolates(fn () => DB::table('deliveries')->insert([
        'order_id' => Order::factory()->create()->id, 'status' => 'voando', 'created_at' => now(), 'updated_at' => now(),
    ])))->toBeTrue()
        ->and(deliveryViolates(fn () => Delivery::factory()->create(['code_attempts' => 6])))->toBeTrue();
});

it('allows one pending offer per delivery', function () {
    $delivery = Delivery::factory()->create();
    $a = User::factory()->create();
    $b = User::factory()->create();

    DeliveryOffer::query()->create(['delivery_id' => $delivery->id, 'courier_id' => $a->id, 'expires_at' => now()->addMinute()]);

    expect(deliveryViolates(fn () => DeliveryOffer::query()->create([
        'delivery_id' => $delivery->id, 'courier_id' => $b->id, 'expires_at' => now()->addMinute(),
    ])))->toBeTrue();

    DeliveryOffer::query()->where('delivery_id', $delivery->id)->update(['status' => 'expired']);

    expect(deliveryViolates(fn () => DeliveryOffer::query()->create([
        'delivery_id' => $delivery->id, 'courier_id' => $b->id, 'expires_at' => now()->addMinute(),
    ])))->toBeFalse();
});

it('keeps the encrypted code out of serialisation', function () {
    $delivery = Delivery::factory()->create();

    expect($delivery->toArray())->not->toHaveKey('code_encrypted')
        ->and($delivery->code_encrypted)->not->toContain('4821');
});

it('refuses coordinates outside the planet', function () {
    $user = User::factory()->create();

    expect(deliveryViolates(fn () => DB::table('courier_presence')->insert([
        'user_id' => $user->id, 'latitude' => 120, 'longitude' => 0, 'created_at' => now(), 'updated_at' => now(),
    ])))->toBeTrue();
});
