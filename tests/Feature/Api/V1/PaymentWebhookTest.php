<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\Payments\Gateways\FakeGateway;

beforeEach(function () {
    config(['payments.fake.webhook_secret' => 'segredo-de-teste']);
    $this->order = Order::factory()->create([
        'status' => OrderStatus::AwaitingPayment, 'payment_method' => PaymentMethod::Mpesa, 'payment_status' => PaymentStatus::Pending,
    ]);
    $this->payment = Payment::factory()->create(['order_id' => $this->order->id, 'amount_minor' => $this->order->total_minor, 'provider_reference' => 'FAKE-REF-1']);
});

function webhook(object $test, array $data, ?string $signature = null, string $provider = 'fake'): Illuminate\Testing\TestResponse
{
    $body = json_encode($data);

    return $test->call('POST', "/api/v1/webhooks/payments/{$provider}", [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_FAKE_SIGNATURE' => $signature ?? FakeGateway::sign($body),
        'HTTP_ACCEPT' => 'application/json',
    ], $body);
}

function paidEvent(object $test, array $overrides = []): array
{
    return array_merge([
        'event_id' => 'evt-1', 'type' => 'payment.updated', 'reference' => 'FAKE-REF-1',
        'amount_minor' => $test->order->total_minor, 'currency' => 'MZN', 'status' => 'paid',
    ], $overrides);
}

it('marks the payment paid and sends the order to the store', function () {
    webhook($this, paidEvent($this))->assertOk()->assertJsonPath('data.received', true);

    expect($this->payment->fresh()->status)->toBe(PaymentAttemptStatus::Paid)
        ->and($this->order->fresh()->status)->toBe(OrderStatus::PendingPartner)
        ->and($this->order->fresh()->payment_status)->toBe(PaymentStatus::Paid);

    $event = PaymentEvent::query()->firstOrFail();
    expect($event->outcome)->toBe('applied')->and($event->processed_at)->not->toBeNull()->and($event->payment_id)->toBe($this->payment->id);
});

it('ignores a duplicate callback', function () {
    webhook($this, paidEvent($this))->assertOk();
    webhook($this, paidEvent($this))->assertOk()->assertJsonPath('data.duplicate', true);

    expect(PaymentEvent::query()->count())->toBe(1)
        ->and(App\Models\OrderStatusHistory::query()->where('order_id', $this->order->id)->count())->toBe(1);
});

it('treats a different event for an already paid payment as harmless', function () {
    webhook($this, paidEvent($this))->assertOk();
    webhook($this, paidEvent($this, ['event_id' => 'evt-2', 'status' => 'failed']))->assertOk();

    expect($this->payment->fresh()->status)->toBe(PaymentAttemptStatus::Paid)
        ->and(PaymentEvent::query()->where('provider_event_id', 'evt-2')->firstOrFail()->outcome)->toBe('ignored_final');
});

it('refuses an invalid signature, stores nothing and changes nothing', function () {
    webhook($this, paidEvent($this), 'assinatura-falsa')->assertStatus(401)->assertJsonPath('error.code', 'invalid_signature');

    expect(PaymentEvent::query()->count())->toBe(0)
        ->and($this->payment->fresh()->status)->toBe(PaymentAttemptStatus::Pending)
        ->and($this->order->fresh()->status)->toBe(OrderStatus::AwaitingPayment);
});

it('does not let a forged event block the genuine one with the same id', function () {
    webhook($this, paidEvent($this), 'falsa')->assertStatus(401);
    webhook($this, paidEvent($this))->assertOk();

    expect($this->payment->fresh()->status)->toBe(PaymentAttemptStatus::Paid);
});

it('does not mark paid when the amount is wrong', function () {
    webhook($this, paidEvent($this, ['amount_minor' => 100]))->assertOk();

    expect($this->payment->fresh()->status)->toBe(PaymentAttemptStatus::Pending)
        ->and($this->order->fresh()->status)->toBe(OrderStatus::AwaitingPayment)
        ->and(PaymentEvent::query()->firstOrFail()->outcome)->toBe('amount_mismatch');
});

it('does not mark paid when the currency is wrong', function () {
    webhook($this, paidEvent($this, ['currency' => 'USD']))->assertOk();

    expect($this->payment->fresh()->status)->toBe(PaymentAttemptStatus::Pending)
        ->and(PaymentEvent::query()->firstOrFail()->outcome)->toBe('currency_mismatch');
});

it('keeps events for unknown references without changing anything', function () {
    webhook($this, paidEvent($this, ['reference' => 'DESCONHECIDA']))->assertOk();

    $event = PaymentEvent::query()->firstOrFail();
    expect($event->payment_id)->toBeNull()->and($event->outcome)->toBe('unknown_payment')
        ->and($this->payment->fresh()->status)->toBe(PaymentAttemptStatus::Pending);
});

it('handles callbacks out of order: failed after paid never undoes the payment', function () {
    webhook($this, paidEvent($this, ['event_id' => 'evt-b']))->assertOk();
    webhook($this, paidEvent($this, ['event_id' => 'evt-a', 'status' => 'pending']))->assertOk();
    webhook($this, paidEvent($this, ['event_id' => 'evt-c', 'status' => 'failed']))->assertOk();

    expect($this->payment->fresh()->status)->toBe(PaymentAttemptStatus::Paid)
        ->and($this->order->fresh()->status)->toBe(OrderStatus::PendingPartner);
});

it('records a failure and lets the order wait for a new attempt', function () {
    webhook($this, paidEvent($this, ['status' => 'failed']))->assertOk();

    expect($this->payment->fresh()->status)->toBe(PaymentAttemptStatus::Failed)
        ->and($this->order->fresh()->payment_status)->toBe(PaymentStatus::Failed)
        ->and($this->order->fresh()->status)->toBe(OrderStatus::AwaitingPayment);
});

it('stores only the safe fields of the payload', function () {
    webhook($this, paidEvent($this, ['phone' => '+258841234567', 'secret' => 'x']))->assertOk();

    expect(PaymentEvent::query()->firstOrFail()->payload)->not->toHaveKey('phone')->not->toHaveKey('secret');
});

it('answers 404 for an unknown provider and 400 for a body it cannot read', function () {
    webhook($this, paidEvent($this), provider: 'inexistente')->assertNotFound();
    $this->call('POST', '/api/v1/webhooks/payments/fake', [], [], [], ['HTTP_ACCEPT' => 'application/json'], 'não é json')->assertStatus(400);
});

it('needs no sign-in, and cash has no webhooks', function () {
    webhook($this, paidEvent($this), provider: 'cash')->assertStatus(400);
});
