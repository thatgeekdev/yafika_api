<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\Gateways\FakeGateway;
use App\Services\Payments\PaymentReconciliationService;
use Illuminate\Support\Facades\Schedule;

beforeEach(function () {
    FakeGateway::reset();
    config(['payments.reconcile_after_minutes' => 3]);
    $this->travelTo(now()->startOfMinute());
});

function pendingElectronicPayment(int $minutesOld, string $reference = 'FAKE-R1'): Payment
{
    $order = Order::factory()->create([
        'status' => OrderStatus::AwaitingPayment, 'payment_method' => PaymentMethod::Mpesa, 'payment_status' => PaymentStatus::Pending,
    ]);

    return Payment::factory()->create([
        'order_id' => $order->id, 'provider_reference' => $reference, 'amount_minor' => $order->total_minor,
        'created_at' => now()->subMinutes($minutesOld),
    ]);
}

it('confirms a payment whose callback never arrived', function () {
    $payment = pendingElectronicPayment(5);
    FakeGateway::complete('FAKE-R1');

    $result = app(PaymentReconciliationService::class)->run();

    expect($result)->toBe(['checked' => 1, 'updated' => 1, 'errors' => 0])
        ->and($payment->fresh()->status)->toBe(PaymentAttemptStatus::Paid)
        ->and($payment->order->fresh()->status)->toBe(OrderStatus::PendingPartner)
        ->and($payment->order->fresh()->payment_status)->toBe(PaymentStatus::Paid);
});

it('records failed and expired payments found at the provider', function () {
    $a = pendingElectronicPayment(5, 'FAKE-A');
    $b = pendingElectronicPayment(5, 'FAKE-B');
    FakeGateway::fail('FAKE-A');
    FakeGateway::expire('FAKE-B');

    app(PaymentReconciliationService::class)->run();

    expect($a->fresh()->status)->toBe(PaymentAttemptStatus::Failed)
        ->and($b->fresh()->status)->toBe(PaymentAttemptStatus::Expired);
});

it('leaves recent payments alone and still-pending ones pending', function () {
    $recent = pendingElectronicPayment(1, 'FAKE-NEW');
    $old = pendingElectronicPayment(10, 'FAKE-OLD');

    $result = app(PaymentReconciliationService::class)->run();

    expect($result['checked'])->toBe(1)
        ->and($result['updated'])->toBe(0)
        ->and($recent->fresh()->status)->toBe(PaymentAttemptStatus::Pending)
        ->and($old->fresh()->status)->toBe(PaymentAttemptStatus::Pending)
        ->and($old->fresh()->last_checked_at)->not->toBeNull();
});

it('does not ask the provider again before the interval has passed', function () {
    pendingElectronicPayment(10);

    expect(app(PaymentReconciliationService::class)->run()['checked'])->toBe(1)
        ->and(app(PaymentReconciliationService::class)->run()['checked'])->toBe(0);

    $this->travel(4)->minutes();

    expect(app(PaymentReconciliationService::class)->run()['checked'])->toBe(1);
});

it('survives an unreachable provider and tries again later', function () {
    $payment = pendingElectronicPayment(5);
    FakeGateway::$unreachable = true;

    expect(app(PaymentReconciliationService::class)->run())->toBe(['checked' => 1, 'updated' => 0, 'errors' => 1])
        ->and($payment->fresh()->status)->toBe(PaymentAttemptStatus::Pending);

    FakeGateway::$unreachable = false;
    FakeGateway::complete('FAKE-R1');

    expect(app(PaymentReconciliationService::class)->run()['updated'])->toBe(1)
        ->and($payment->fresh()->status)->toBe(PaymentAttemptStatus::Paid);
});

it('never queries cash payments or payments already finished', function () {
    $order = Order::factory()->create();
    Payment::factory()->create(['order_id' => $order->id, 'provider' => 'cash', 'method' => PaymentMethod::Cash, 'provider_reference' => null, 'created_at' => now()->subHour()]);
    Payment::factory()->paid()->create(['created_at' => now()->subHour()]);

    expect(app(PaymentReconciliationService::class)->run()['checked'])->toBe(0);
});

it('is available as a command and scheduled every minute', function () {
    pendingElectronicPayment(5);
    FakeGateway::complete('FAKE-R1');

    $this->artisan('payments:reconcile')->expectsOutputToContain('actualizados: 1')->assertSuccessful();

    $event = collect(Schedule::events())->first(fn ($e) => str_contains((string) $e->command, 'payments:reconcile'));
    expect($event)->not->toBeNull()->and($event->expression)->toBe('* * * * *');
});
