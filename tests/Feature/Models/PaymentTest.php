<?php

use App\Enums\PaymentAttemptStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function paymentViolates(Closure $callback): void
{
    expect(fn () => DB::transaction($callback))->toThrow(QueryException::class);
}

it('belongs to an order, which can have several attempts', function () {
    $order = Order::factory()->create();

    Payment::factory()->withStatus(PaymentAttemptStatus::Failed)->create(['order_id' => $order->id]);
    Payment::factory()->create(['order_id' => $order->id]);

    expect(Payment::query()->where('order_id', $order->id)->count())->toBe(2);
});

it('allows only one attempt in progress per order', function () {
    $order = Order::factory()->create();
    Payment::factory()->create(['order_id' => $order->id, 'status' => PaymentAttemptStatus::Pending]);

    paymentViolates(fn () => Payment::factory()->create(['order_id' => $order->id, 'status' => PaymentAttemptStatus::Created]));
    paymentViolates(fn () => Payment::factory()->create(['order_id' => $order->id, 'status' => PaymentAttemptStatus::Pending]));
});

it('allows only one paid attempt per order, so nobody is charged twice', function () {
    $order = Order::factory()->create();
    Payment::factory()->paid()->create(['order_id' => $order->id]);

    paymentViolates(fn () => Payment::factory()->paid()->create(['order_id' => $order->id]));
});

it('keeps provider references unique per provider', function () {
    $first = Payment::factory()->create(['provider_reference' => 'REF-1']);

    paymentViolates(fn () => Payment::factory()->create(['provider_reference' => 'REF-1']));

    // Outro fornecedor pode ter a mesma referência; a ausência de referência repete-se.
    Payment::factory()->create(['provider' => 'other', 'provider_reference' => 'REF-1']);
    Payment::factory()->withStatus(PaymentAttemptStatus::Failed)->create(['provider_reference' => null]);
    Payment::factory()->withStatus(PaymentAttemptStatus::Failed)->create(['provider_reference' => null]);

    expect($first->exists)->toBeTrue();
});

it('keeps one idempotency key per order', function () {
    $order = Order::factory()->create();
    Payment::factory()->withStatus(PaymentAttemptStatus::Failed)->create(['order_id' => $order->id, 'idempotency_key' => 'chave-pagamento-1']);

    paymentViolates(fn () => Payment::factory()->create(['order_id' => $order->id, 'idempotency_key' => 'chave-pagamento-1']));
});

it('refuses invalid statuses, methods, negative amounts and paid without a date', function () {
    $payment = Payment::factory()->create();

    paymentViolates(fn () => DB::table('payments')->where('id', $payment->id)->update(['status' => 'mystery']));
    paymentViolates(fn () => DB::table('payments')->where('id', $payment->id)->update(['method' => 'bitcoin']));
    paymentViolates(fn () => Payment::factory()->create(['amount_minor' => -1]));
    paymentViolates(fn () => DB::table('payments')->where('id', $payment->id)->update(['status' => 'paid']));
});

it('stores each provider event once', function () {
    $payment = Payment::factory()->create();

    $event = PaymentEvent::query()->create([
        'payment_id' => $payment->id, 'provider' => 'fake', 'provider_event_id' => 'evt-1', 'type' => 'payment.succeeded',
        'payload' => ['reference' => $payment->provider_reference], 'authentic' => true, 'received_at' => now(),
    ]);

    expect($event->refresh()->payload['reference'])->toBe($payment->provider_reference)
        ->and($payment->events)->toHaveCount(1);

    paymentViolates(fn () => PaymentEvent::query()->create([
        'provider' => 'fake', 'provider_event_id' => 'evt-1', 'type' => 'payment.succeeded',
        'payload' => [], 'authentic' => true, 'received_at' => now(),
    ]));

    // Outro fornecedor pode ter o mesmo id de evento.
    PaymentEvent::query()->create([
        'provider' => 'other', 'provider_event_id' => 'evt-1', 'type' => 'x',
        'payload' => [], 'authentic' => false, 'received_at' => now(),
    ]);
});

it('keeps events that could not be matched to a payment', function () {
    $event = PaymentEvent::query()->create([
        'payment_id' => null, 'provider' => 'fake', 'provider_event_id' => 'evt-orphan', 'type' => 'payment.succeeded',
        'payload' => ['reference' => 'DESCONHECIDA'], 'authentic' => true, 'received_at' => now(),
    ]);

    expect($event->payment_id)->toBeNull();
});
