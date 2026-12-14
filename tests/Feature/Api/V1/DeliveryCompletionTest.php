<?php

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->courier = approvedCourier();
    Sanctum::actingAs($this->courier);

    $this->order = Order::factory()->create([
        'status' => OrderStatus::ReadyForPickup,
        'payment_method' => PaymentMethod::Cash,
        'payment_status' => PaymentStatus::Pending,
        'items_subtotal_minor' => 100000, 'delivery_fee_minor' => 10000, 'total_minor' => 110000,
        'courier_amount_minor' => 8000, 'commission_bps' => 1000, 'commission_minor' => 10000, 'store_amount_minor' => 90000,
    ]);
    $this->payment = Payment::factory()->create([
        'order_id' => $this->order->id, 'method' => PaymentMethod::Cash, 'provider' => 'cash',
        'amount_minor' => 110000, 'currency' => $this->order->currency, 'status' => PaymentAttemptStatus::Pending,
    ]);
    $this->delivery = Delivery::factory()->assignedTo($this->courier)->create([
        'order_id' => $this->order->id, 'status' => DeliveryStatus::AtDestination,
        'code_encrypted' => Crypt::encryptString('4821'),
    ]);
});

it('completes the delivery with the right code, pays the cash and posts the ledger', function () {
    $this->postJson("/api/v1/courier/deliveries/{$this->delivery->id}/complete", ['code' => '4821'])
        ->assertOk()->assertJsonPath('data.status', 'delivered')->assertJsonPath('data.order_status', 'completed');

    expect($this->delivery->fresh()->delivered_at)->not->toBeNull()
        ->and($this->order->fresh()->status)->toBe(OrderStatus::Completed)
        ->and($this->order->fresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($this->payment->fresh()->status)->toBe(PaymentAttemptStatus::Paid)
        ->and(LedgerEntry::query()->where('order_id', $this->order->id)->where('account_type', 'courier')->value('amount_minor'))->toBe(8000);
});

it('counts wrong codes and tells how many are left', function () {
    $this->postJson("/api/v1/courier/deliveries/{$this->delivery->id}/complete", ['code' => '0000'])
        ->assertStatus(422)->assertJsonPath('error.code', 'code_invalid')->assertJsonPath('error.details.attempts_left', 4);

    expect($this->delivery->fresh()->code_attempts)->toBe(1)
        ->and($this->delivery->fresh()->status)->toBe(DeliveryStatus::AtDestination);
});

it('locks after five wrong attempts, even for the right code, until an operator unlocks', function () {
    foreach (range(1, 4) as $i) {
        $this->postJson("/api/v1/courier/deliveries/{$this->delivery->id}/complete", ['code' => '1111'])->assertStatus(422);
    }
    $this->postJson("/api/v1/courier/deliveries/{$this->delivery->id}/complete", ['code' => '1111'])
        ->assertStatus(423)->assertJsonPath('error.code', 'code_locked');

    $this->postJson("/api/v1/courier/deliveries/{$this->delivery->id}/complete", ['code' => '4821'])
        ->assertStatus(423);
    expect($this->delivery->fresh()->status)->toBe(DeliveryStatus::AtDestination);

    Sanctum::actingAs(User::factory()->create()->assignRole(RoleName::Operador->value));
    $this->postJson("/api/v1/admin/deliveries/{$this->delivery->id}/unlock-code")->assertOk();
    expect(AuditLog::query()->where('action', 'delivery.code_unlocked')->exists())->toBeTrue();

    Sanctum::actingAs($this->courier);
    $this->postJson("/api/v1/courier/deliveries/{$this->delivery->id}/complete", ['code' => '4821'])->assertOk();
});

it('does not let anyone but an operator unlock', function () {
    $this->postJson("/api/v1/admin/deliveries/{$this->delivery->id}/unlock-code")->assertForbidden();
});

it('only completes after arriving at the destination, and only own deliveries', function () {
    $this->delivery->forceFill(['status' => DeliveryStatus::PickedUp])->save();
    $this->postJson("/api/v1/courier/deliveries/{$this->delivery->id}/complete", ['code' => '4821'])
        ->assertStatus(409)->assertJsonPath('error.code', 'invalid_delivery_transition');

    $other = Delivery::factory()->assignedTo(approvedCourier())->create(['status' => DeliveryStatus::AtDestination]);
    $this->postJson("/api/v1/courier/deliveries/{$other->id}/complete", ['code' => '1234'])->assertNotFound();
});

it('validates the code format', function () {
    $this->postJson("/api/v1/courier/deliveries/{$this->delivery->id}/complete", ['code' => '12'])->assertStatus(422);
    $this->postJson("/api/v1/courier/deliveries/{$this->delivery->id}/complete", [])->assertStatus(422);
    expect($this->delivery->fresh()->code_attempts)->toBe(0);
});

it('never shows or logs the code', function () {
    Log::spy();

    $wrong = $this->postJson("/api/v1/courier/deliveries/{$this->delivery->id}/complete", ['code' => '7777']);
    $right = $this->postJson("/api/v1/courier/deliveries/{$this->delivery->id}/complete", ['code' => '4821']);

    expect($wrong->getContent())->not->toContain('4821')->and($wrong->getContent())->not->toContain('7777')
        ->and($right->getContent())->not->toContain('4821')
        ->and(json_encode(AuditLog::query()->get()->toArray()))->not->toContain('4821');

    Log::shouldNotHaveReceived('warning', fn ($message, $context = []) => str_contains(json_encode($context), '4821'));
    expect($this->delivery->fresh()->toArray())->not->toHaveKey('code_encrypted');
});

it('still completes the delivery when the store has no commission yet, and posts later', function () {
    $this->order->forceFill(['commission_bps' => null, 'commission_minor' => null, 'store_amount_minor' => null])->save();
    // Sem comissão, as restrições da encomenda exigem coerência; o teste só precisa dos nulos.

    $this->postJson("/api/v1/courier/deliveries/{$this->delivery->id}/complete", ['code' => '4821'])->assertOk();

    expect(LedgerEntry::query()->count())->toBe(0);

    $this->order->forceFill(['commission_bps' => 1000, 'commission_minor' => 10000, 'store_amount_minor' => 90000])->save();
    $this->artisan('ledger:post-pending')->assertSuccessful();

    expect(LedgerEntry::query()->where('order_id', $this->order->id)->count())->toBe(4);
});

it('records a failed delivery with reason and leaves the order for the operator', function () {
    $this->postJson("/api/v1/courier/deliveries/{$this->delivery->id}/fail", ['reason' => 'customer_absent'])
        ->assertOk()->assertJsonPath('data.status', 'failed');

    expect($this->delivery->fresh()->failure_reason->value)->toBe('customer_absent')
        ->and($this->order->fresh()->status)->toBe(OrderStatus::ReadyForPickup)
        ->and(AuditLog::query()->where('action', 'delivery.failed')->exists())->toBeTrue();
});

it('asks for a note when the reason is other, and rejects unknown reasons', function () {
    $this->postJson("/api/v1/courier/deliveries/{$this->delivery->id}/fail", ['reason' => 'other'])->assertStatus(422);
    $this->postJson("/api/v1/courier/deliveries/{$this->delivery->id}/fail", ['reason' => 'because'])->assertStatus(422);
    $this->postJson("/api/v1/courier/deliveries/{$this->delivery->id}/fail", ['reason' => 'other', 'note' => 'Portão fechado.'])->assertOk();
});
