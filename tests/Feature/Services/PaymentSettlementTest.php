<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Services\Payments\PaymentSettlementService;

beforeEach(function () {
    $this->order = Order::factory()->create([
        'status' => OrderStatus::AwaitingPayment,
        'payment_method' => PaymentMethod::Mpesa,
        'payment_status' => PaymentStatus::Pending,
    ]);
    $this->payment = Payment::factory()->create(['order_id' => $this->order->id, 'amount_minor' => $this->order->total_minor]);
    $this->settle = app(PaymentSettlementService::class);
});

it('marks the payment paid and sends the order to the store', function () {
    $result = $this->settle->apply($this->payment->id, PaymentAttemptStatus::Paid, $this->order->total_minor, 'MZN');

    expect($result)->toBe('applied')
        ->and($this->payment->fresh()->status)->toBe(PaymentAttemptStatus::Paid)
        ->and($this->payment->fresh()->paid_at)->not->toBeNull()
        ->and($this->order->fresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($this->order->fresh()->status)->toBe(OrderStatus::PendingPartner);

    $entry = OrderStatusHistory::query()->where('order_id', $this->order->id)->firstOrFail();
    expect($entry->actor_type)->toBe('system')->and($entry->to_status)->toBe(OrderStatus::PendingPartner);
});

it('does not mark paid when the amount differs', function () {
    $result = $this->settle->apply($this->payment->id, PaymentAttemptStatus::Paid, $this->order->total_minor - 1, 'MZN');

    expect($result)->toBe('amount_mismatch')
        ->and($this->payment->fresh()->status)->toBe(PaymentAttemptStatus::Pending)
        ->and($this->order->fresh()->status)->toBe(OrderStatus::AwaitingPayment)
        ->and($this->order->fresh()->payment_status)->toBe(PaymentStatus::Pending);
});

it('does not mark paid when the currency differs', function () {
    expect($this->settle->apply($this->payment->id, PaymentAttemptStatus::Paid, $this->order->total_minor, 'USD'))->toBe('currency_mismatch')
        ->and($this->payment->fresh()->status)->toBe(PaymentAttemptStatus::Pending);
});

it('accepts a status query that carries no amount', function () {
    expect($this->settle->apply($this->payment->id, PaymentAttemptStatus::Paid))->toBe('applied');
});

it('applying paid twice changes nothing the second time', function () {
    $this->settle->apply($this->payment->id, PaymentAttemptStatus::Paid, $this->order->total_minor, 'MZN');
    $result = $this->settle->apply($this->payment->id, PaymentAttemptStatus::Paid, $this->order->total_minor, 'MZN');

    expect($result)->toBe('ignored_final')
        ->and(OrderStatusHistory::query()->where('order_id', $this->order->id)->count())->toBe(1);
});

it('never undoes a paid payment from a later failed or expired event', function (PaymentAttemptStatus $late) {
    $this->settle->apply($this->payment->id, PaymentAttemptStatus::Paid);

    expect($this->settle->apply($this->payment->id, $late))->toBe('ignored_final')
        ->and($this->payment->fresh()->status)->toBe(PaymentAttemptStatus::Paid)
        ->and($this->order->fresh()->payment_status)->toBe(PaymentStatus::Paid);
})->with([PaymentAttemptStatus::Failed, PaymentAttemptStatus::Expired, PaymentAttemptStatus::Cancelled]);

it('records a failed payment and leaves the order waiting so the customer can retry', function () {
    $result = $this->settle->apply($this->payment->id, PaymentAttemptStatus::Failed, failureCode: 'declined');

    expect($result)->toBe('applied')
        ->and($this->payment->fresh()->status)->toBe(PaymentAttemptStatus::Failed)
        ->and($this->payment->fresh()->failure_code)->toBe('declined')
        ->and($this->order->fresh()->payment_status)->toBe(PaymentStatus::Failed)
        ->and($this->order->fresh()->status)->toBe(OrderStatus::AwaitingPayment);
});

it('records an expired payment', function () {
    $this->settle->apply($this->payment->id, PaymentAttemptStatus::Expired);

    expect($this->payment->fresh()->status)->toBe(PaymentAttemptStatus::Expired)
        ->and($this->order->fresh()->payment_status)->toBe(PaymentStatus::Expired);
});

it('ignores a pending report for a payment that is already pending', function () {
    expect($this->settle->apply($this->payment->id, PaymentAttemptStatus::Pending))->toBe('ignored_unchanged');
});

it('accepts a late "paid" after the attempt expired, because the money arrived', function () {
    $this->settle->apply($this->payment->id, PaymentAttemptStatus::Expired);
    $result = $this->settle->apply($this->payment->id, PaymentAttemptStatus::Paid, $this->order->total_minor, 'MZN');

    expect($result)->toBe('applied')
        ->and($this->payment->fresh()->status)->toBe(PaymentAttemptStatus::Paid)
        ->and($this->order->fresh()->status)->toBe(OrderStatus::PendingPartner);
});

it('keeps a cancelled order cancelled when the payment arrives late, flagging it as paid for a refund', function () {
    $this->order->update(['status' => OrderStatus::Cancelled, 'payment_status' => PaymentStatus::Expired]);

    $result = $this->settle->apply($this->payment->id, PaymentAttemptStatus::Paid, $this->order->total_minor, 'MZN');

    expect($result)->toBe('applied')
        ->and($this->payment->fresh()->status)->toBe(PaymentAttemptStatus::Paid)
        ->and($this->order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($this->order->fresh()->payment_status)->toBe(PaymentStatus::Paid);
});
