<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Services\Ledger\LedgerPostingService;
use App\Services\Payments\Gateways\FakeGateway;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    FakeGateway::reset();
    config(['payments.mpesa.driver' => 'fake']);

    $this->order = Order::factory()->create([
        'status' => OrderStatus::PendingPartner, 'payment_method' => PaymentMethod::Mpesa, 'payment_status' => PaymentStatus::Paid,
        'commission_bps' => 1000, 'commission_minor' => 7000, 'store_amount_minor' => 63000,
    ]);
    $this->payment = Payment::factory()->paid()->create(['order_id' => $this->order->id, 'amount_minor' => $this->order->total_minor]);
    $this->admin = User::factory()->create()->assignRole(RoleName::Admin->value);
    Sanctum::actingAs($this->admin);
});

function refundCall($test, array $body = ['reason' => 'Pedido errado'], string $key = 'refund-key-0001', ?int $paymentId = null)
{
    return $test->postJson('/api/v1/admin/payments/'.($paymentId ?? $test->payment->id).'/refunds', $body, ['Idempotency-Key' => $key]);
}

it('refunds the full amount, updates the order and audits it', function () {
    refundCall($this)->assertCreated()
        ->assertJsonPath('data.amount_minor', 85782)
        ->assertJsonPath('data.status', 'succeeded');

    expect($this->order->fresh()->payment_status)->toBe(PaymentStatus::Refunded)
        ->and(FakeGateway::$refunds)->toHaveCount(1)
        ->and(FakeGateway::$refunds[0]['amount'])->toBe(85782)
        ->and(AuditLog::query()->where('action', 'payment.refunded')->where('actor_id', $this->admin->id)->count())->toBe(1);
});

it('refunds part of it, then the rest, and never more than was paid', function () {
    refundCall($this, ['amount_minor' => 20000, 'reason' => 'Item em falta'], 'refund-key-0001')->assertCreated();
    expect($this->order->fresh()->payment_status)->toBe(PaymentStatus::PartiallyRefunded);

    refundCall($this, ['amount_minor' => 70000, 'reason' => 'Demais'], 'refund-key-0002')
        ->assertStatus(422)->assertJsonPath('error.code', 'refund_exceeds_paid')->assertJsonPath('error.details.remaining_minor', 65782);

    refundCall($this, ['reason' => 'Resto do valor'], 'refund-key-0003')->assertCreated()->assertJsonPath('data.amount_minor', 65782);

    expect($this->order->fresh()->payment_status)->toBe(PaymentStatus::Refunded)
        ->and((int) Refund::query()->where('status', 'succeeded')->sum('amount_minor'))->toBe(85782);

    refundCall($this, ['reason' => 'Mais uma vez'], 'refund-key-0004')->assertStatus(422);
});

it('is idempotent and rejects a reused key with different data', function () {
    refundCall($this)->assertCreated();
    refundCall($this)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
    refundCall($this, ['amount_minor' => 100, 'reason' => 'Outra coisa'])->assertStatus(409)->assertJsonPath('error.code', 'idempotency_key_reused');

    expect(Refund::query()->count())->toBe(1)->and(FakeGateway::$refunds)->toHaveCount(1);
});

it('reverses the ledger on a full refund only', function () {
    $courier = User::factory()->create();
    app(LedgerPostingService::class)->postOrderCompleted($this->order, $courier->id);

    refundCall($this, ['amount_minor' => 1000, 'reason' => 'Desconto parcial'], 'refund-key-0001')->assertCreated();
    expect(LedgerEntry::query()->count())->toBe(4);

    refundCall($this, ['reason' => 'Resto do valor'], 'refund-key-0002')->assertCreated();
    expect(LedgerEntry::query()->count())->toBe(8);
});

it('records a failed refund when the provider fails and lets the admin retry', function () {
    FakeGateway::$unreachable = true;

    refundCall($this)->assertStatus(502)->assertJsonPath('error.code', 'provider_refund_failed');

    expect(Refund::query()->first()->status)->toBe('failed')
        ->and($this->order->fresh()->payment_status)->toBe(PaymentStatus::Paid);

    FakeGateway::$unreachable = false;
    refundCall($this, key: 'refund-key-0002')->assertCreated();
});

it('refuses cash, unpaid payments and unknown payments', function () {
    $cash = Payment::factory()->paid()->create(['provider' => 'cash', 'method' => PaymentMethod::Cash, 'provider_reference' => null]);
    refundCall($this, paymentId: $cash->id)->assertStatus(409)->assertJsonPath('error.code', 'manual_refund_required');

    $pending = Payment::factory()->create();
    refundCall($this, paymentId: $pending->id)->assertStatus(409)->assertJsonPath('error.code', 'payment_not_refundable');

    refundCall($this, paymentId: 999999)->assertNotFound();
});

it('is for administrators only and needs a reason and a key', function () {
    Sanctum::actingAs(User::factory()->create()->assignRole(RoleName::Operador->value));
    refundCall($this)->assertForbidden();

    Sanctum::actingAs(User::factory()->create());
    refundCall($this)->assertForbidden();

    Sanctum::actingAs($this->admin);
    refundCall($this, ['reason' => 'x'])->assertStatus(422);
    $this->postJson("/api/v1/admin/payments/{$this->payment->id}/refunds", ['reason' => 'Pedido errado'])
        ->assertStatus(400)->assertJsonPath('error.code', 'idempotency_key_required');

    expect(Refund::query()->count())->toBe(0);
});

it('needs a token', function () {
    $this->app['auth']->forgetGuards();
    $this->postJson("/api/v1/admin/payments/{$this->payment->id}/refunds", ['reason' => 'Pedido errado'], ['Idempotency-Key' => 'refund-key-0001'])->assertUnauthorized();
});
