<?php

use App\Enums\DeliveryFailureReason;
use App\Enums\DeliveryStatus;
use App\Enums\OfferStatus;
use App\Enums\OrderActor;
use App\Enums\OrderStatus;
use App\Exceptions\ApiException;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\Order;
use App\Models\User;
use App\Services\Delivery\DeliveryService;
use App\Services\Delivery\DeliveryStateMachine;
use App\Services\Orders\OrderTransitionService;
use Illuminate\Support\Facades\Crypt;

function operatorUser(): User
{
    test()->seed(Database\Seeders\RolesAndPermissionsSeeder::class);

    return User::factory()->create()->assignRole(App\Enums\RoleName::Operador->value);
}

beforeEach(function () {
    $this->service = app(DeliveryService::class);
    $this->machine = new DeliveryStateMachine;
});

it('allows exactly the documented transitions', function () {
    $allowed = [
        'unassigned' => ['offered', 'cancelled'],
        'offered' => ['assigned', 'unassigned', 'cancelled'],
        'assigned' => ['at_store', 'unassigned', 'cancelled'],
        'at_store' => ['picked_up', 'unassigned', 'cancelled'],
        'picked_up' => ['at_destination', 'failed', 'cancelled'],
        'at_destination' => ['delivered', 'failed', 'cancelled'],
        'delivered' => [], 'failed' => [], 'cancelled' => [],
    ];

    foreach (DeliveryStatus::cases() as $from) {
        foreach (DeliveryStatus::cases() as $to) {
            expect($this->machine->canMove($from, $to))
                ->toBe(in_array($to->value, $allowed[$from->value], true), "{$from->value} -> {$to->value}");
        }
    }
});

it('creates one delivery with a four digit encrypted code when the store accepts', function () {
    $order = Order::factory()->create(['status' => OrderStatus::PendingPartner]);

    app(OrderTransitionService::class)->transition($order, OrderStatus::Accepted, OrderActor::Operator, operatorUser());

    $delivery = Delivery::query()->where('order_id', $order->id)->sole();

    expect($delivery->status)->toBe(DeliveryStatus::Unassigned)
        ->and(Crypt::decryptString($delivery->code_encrypted))->toMatch('/^\d{4}$/')
        ->and($delivery->code_expires_at)->not->toBeNull();
});

it('is idempotent: asking twice returns the same open delivery', function () {
    $order = Order::factory()->create();

    $a = $this->service->createForOrder($order);
    $b = $this->service->createForOrder($order);

    expect($b->id)->toBe($a->id)->and(Delivery::query()->count())->toBe(1);
});

it('stamps the time of each step', function () {
    $courier = User::factory()->create();
    $delivery = Delivery::factory()->create();

    $this->service->transition($delivery, DeliveryStatus::Offered);
    $this->service->transition($delivery, DeliveryStatus::Assigned, ['courier_id' => $courier->id]);
    $this->service->transition($delivery, DeliveryStatus::AtStore);
    $this->service->transition($delivery, DeliveryStatus::PickedUp);
    $this->service->transition($delivery, DeliveryStatus::AtDestination);
    $done = $this->service->transition($delivery, DeliveryStatus::Delivered);

    expect($done->offered_at)->not->toBeNull()
        ->and($done->assigned_at)->not->toBeNull()
        ->and($done->arrived_store_at)->not->toBeNull()
        ->and($done->picked_up_at)->not->toBeNull()
        ->and($done->arrived_destination_at)->not->toBeNull()
        ->and($done->delivered_at)->not->toBeNull()
        ->and($done->courier_id)->toBe($courier->id);
});

it('refuses invalid transitions with a clear error and changes nothing', function () {
    $delivery = Delivery::factory()->create();

    expect(fn () => $this->service->transition($delivery, DeliveryStatus::PickedUp))
        ->toThrow(ApiException::class);

    expect($delivery->fresh()->status)->toBe(DeliveryStatus::Unassigned);

    $done = Delivery::factory()->create(['status' => DeliveryStatus::Cancelled]);
    expect(fn () => $this->service->transition($done, DeliveryStatus::Offered))->toThrow(ApiException::class);
});

it('returns to the queue without a courier when released', function () {
    $courier = User::factory()->create();
    $delivery = Delivery::factory()->assignedTo($courier)->create();

    $released = $this->service->transition($delivery, DeliveryStatus::Unassigned);

    expect($released->courier_id)->toBeNull()
        ->and($released->assigned_at)->toBeNull()
        ->and($released->status)->toBe(DeliveryStatus::Unassigned);
});

it('keeps the failure reason when a delivery fails', function () {
    $delivery = Delivery::factory()->create(['status' => DeliveryStatus::AtDestination, 'courier_id' => User::factory()->create()->id]);

    $failed = $this->service->transition($delivery, DeliveryStatus::Failed, [
        'failure_reason' => DeliveryFailureReason::CustomerAbsent, 'failure_note' => 'Ninguém atendeu.',
    ]);

    expect($failed->failure_reason)->toBe(DeliveryFailureReason::CustomerAbsent)
        ->and($failed->failed_at)->not->toBeNull();
});

it('cancels the delivery and its pending offer when the order is cancelled', function () {
    $order = Order::factory()->create(['status' => OrderStatus::Accepted]);
    $delivery = $this->service->createForOrder($order);
    $offer = DeliveryOffer::query()->create([
        'delivery_id' => $delivery->id, 'courier_id' => User::factory()->create()->id, 'expires_at' => now()->addMinute(),
    ]);
    $this->service->transition($delivery, DeliveryStatus::Offered);

    $this->service->cancelForOrder($order);

    expect($delivery->fresh()->status)->toBe(DeliveryStatus::Cancelled)
        ->and($offer->fresh()->status)->toBe(OfferStatus::Cancelled);
});
