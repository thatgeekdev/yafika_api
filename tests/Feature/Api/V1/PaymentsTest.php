<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\StoreMember;
use App\Models\User;
use App\Services\Payments\Gateways\FakeGateway;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['payments.mpesa.driver' => 'fake']);
    FakeGateway::reset();

    $this->order = Order::factory()->create([
        'status' => OrderStatus::AwaitingPayment,
        'payment_method' => PaymentMethod::Mpesa,
        'payment_status' => PaymentStatus::Pending,
    ]);
    $this->user = $this->order->customer;
    $this->user->update(['phone' => '+258841234567']);
    Sanctum::actingAs($this->user);
});

function pay(object $test, ?int $orderId = null, array $body = [], string $key = 'pagamento-chave-1'): Illuminate\Testing\TestResponse
{
    return $test->postJson('/api/v1/orders/'.($orderId ?? $test->order->id).'/payments', $body, ['Idempotency-Key' => $key]);
}

it('starts a payment for an order awaiting payment, with the number masked', function () {
    $response = pay($this)
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.method', 'mpesa')
        ->assertJsonPath('data.amount_minor', $this->order->total_minor)
        ->assertJsonPath('data.currency', 'MZN')
        ->assertJsonPath('data.payer_hint', '+258 84 *** **67');

    $payment = Payment::query()->firstOrFail();

    expect($payment->provider)->toBe('fake')
        ->and($payment->provider_reference)->toStartWith('FAKE-')
        ->and($payment->amount_minor)->toBe($this->order->total_minor)
        ->and($response->getContent())->not->toContain('841234567')->not->toContain($payment->provider_reference)
        ->and($this->order->fresh()->status)->toBe(OrderStatus::AwaitingPayment);
});

it('uses the phone sent in the request when there is one', function () {
    pay($this, body: ['phone' => '85 987 6543'])
        ->assertCreated()
        ->assertJsonPath('data.payer_hint', '+258 85 *** **43');
});

it('rejects an invalid phone, and asks for one when the account has none', function () {
    pay($this, body: ['phone' => '123'])->assertUnprocessable()->assertJsonValidationErrors('phone', 'error.details.fields');

    $this->user->forceFill(['email' => 'cliente@exemplo.test', 'phone' => null])->save();
    pay($this, key: 'pagamento-chave-2')->assertUnprocessable()->assertJsonPath('error.code', 'payer_phone_required');

    expect(Payment::query()->count())->toBe(0);
});

it('returns the same payment when the same request is repeated', function () {
    $first = pay($this)->assertCreated();
    $second = pay($this)->assertOk()->assertHeader('Idempotent-Replayed', 'true');

    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and(Payment::query()->count())->toBe(1);
});

it('refuses a key reused with a different phone', function () {
    pay($this)->assertCreated();

    pay($this, body: ['phone' => '85 987 6543'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'idempotency_key_reused');
});

it('requires a valid Idempotency-Key', function () {
    $this->postJson("/api/v1/orders/{$this->order->id}/payments")
        ->assertStatus(400)
        ->assertJsonPath('error.code', 'idempotency_key_required');
});

it('refuses a second payment while one is in progress', function () {
    pay($this)->assertCreated();

    pay($this, key: 'pagamento-chave-2')
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'payment_in_progress');

    expect(Payment::query()->count())->toBe(1);
});

it('lets the customer try again after a failed attempt', function () {
    pay($this)->assertCreated();
    Payment::query()->firstOrFail()->forceFill(['status' => PaymentAttemptStatus::Failed])->save();

    pay($this, key: 'pagamento-chave-2')->assertCreated();

    expect(Payment::query()->count())->toBe(2)
        ->and(Payment::query()->where('status', 'pending')->count())->toBe(1);
});

it('refuses to charge an order that is already paid', function () {
    Payment::factory()->paid()->create(['order_id' => $this->order->id, 'amount_minor' => $this->order->total_minor]);

    pay($this)->assertStatus(409)->assertJsonPath('error.code', 'payment_already_paid');
});

it('refuses cash orders, and orders that are no longer payable', function () {
    $cash = Order::factory()->create(['user_id' => $this->user->id, 'delivery_quote_id' => App\Models\DeliveryQuote::factory()->create(['user_id' => $this->user->id])->id]);
    pay($this, $cash->id)->assertStatus(409)->assertJsonPath('error.code', 'payment_not_required');

    $this->order->update(['status' => OrderStatus::Cancelled]);
    pay($this, key: 'pagamento-chave-2')->assertStatus(409)->assertJsonPath('error.code', 'order_not_payable');

    $this->order->update(['status' => OrderStatus::PendingPartner]);
    pay($this, key: 'pagamento-chave-3')->assertStatus(409)->assertJsonPath('error.code', 'order_not_payable');
});

it('answers 404 for another customer\'s order', function () {
    Sanctum::actingAs(User::factory()->create(['phone' => '+258842222222']));

    pay($this)->assertNotFound();

    expect(Payment::query()->count())->toBe(0);
});

it('answers 502 and lets the customer retry when the provider is unreachable', function () {
    FakeGateway::$unreachable = true;

    pay($this)->assertStatus(502)->assertJsonPath('error.code', 'provider_unavailable');

    $payment = Payment::query()->firstOrFail();
    expect($payment->status)->toBe(PaymentAttemptStatus::Failed)
        ->and($payment->failure_code)->toBe('provider_unreachable')
        ->and($this->order->fresh()->payment_status)->toBe(PaymentStatus::Failed);

    FakeGateway::$unreachable = false;
    pay($this, key: 'pagamento-chave-2')->assertCreated();
});

it('is unavailable while no electronic provider is configured', function () {
    config(['payments.mpesa.driver' => null]);

    pay($this)->assertStatus(409)->assertJsonPath('error.code', 'payment_not_required');
});

it('shows the latest payment on the order', function () {
    pay($this)->assertCreated();

    $this->getJson("/api/v1/orders/{$this->order->id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'awaiting_payment')
        ->assertJsonPath('data.payment.status', 'pending')
        ->assertJsonPath('data.payment.method', 'mpesa');
});

describe('placing orders with electronic payment', function () {
    beforeEach(function () {
        $this->store = $this->order->store;
        StoreMember::factory()->create(['store_id' => $this->store->id, 'user_id' => User::factory()->create()->id]);
    });

    it('keeps an unpaid order away from the store queue', function () {
        $staff = StoreMember::query()->where('store_id', $this->store->id)->firstOrFail()->user;
        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/partner/orders')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.pending_count', 0);
    });
});
