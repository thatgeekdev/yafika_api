<?php

use App\Enums\DeliveryStatus;
use App\Enums\PaymentMethod;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\CashRemittance;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

function deliveredCash(User $courier, int $total, PaymentMethod $method = PaymentMethod::Cash): void
{
    $order = Order::factory()->create([
        'payment_method' => $method,
        'items_subtotal_minor' => $total - 10000, 'delivery_fee_minor' => 10000, 'total_minor' => $total, 'courier_amount_minor' => 8000,
    ]);
    Delivery::factory()->assignedTo($courier)->create(['order_id' => $order->id, 'status' => DeliveryStatus::Delivered, 'delivered_at' => now()]);
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->courier = approvedCourier();
    $this->operator = User::factory()->create()->assignRole(RoleName::Operador->value);
});

it('holds the cash collected on delivered cash orders, not electronic ones', function () {
    deliveredCash($this->courier, 110000);
    deliveredCash($this->courier, 60000);
    deliveredCash($this->courier, 90000, PaymentMethod::Mpesa);

    Sanctum::actingAs($this->operator);
    $this->getJson("/api/v1/admin/couriers/{$this->courier->id}/cash")
        ->assertOk()->assertJsonPath('data.collected_minor', 170000)->assertJsonPath('data.held_minor', 170000);

    Sanctum::actingAs($this->courier);
    $this->getJson('/api/v1/courier/cash')->assertOk()->assertJsonPath('data.held_minor', 170000);
});

it('records a remittance and reduces what the courier holds', function () {
    deliveredCash($this->courier, 110000);
    Sanctum::actingAs($this->operator);

    $this->postJson("/api/v1/admin/couriers/{$this->courier->id}/cash-remittances", ['amount_minor' => 50000, 'note' => 'Entrega no escritório'])
        ->assertCreated()->assertJsonPath('data.held_minor', 60000);

    expect(AuditLog::query()->where('action', 'cash.remitted')->exists())->toBeTrue();
});

it('refuses a remittance larger than the cash held', function () {
    deliveredCash($this->courier, 110000);
    Sanctum::actingAs($this->operator);

    $this->postJson("/api/v1/admin/couriers/{$this->courier->id}/cash-remittances", ['amount_minor' => 110001])
        ->assertStatus(422)->assertJsonPath('error.code', 'remittance_exceeds_cash');
    $this->postJson("/api/v1/admin/couriers/{$this->courier->id}/cash-remittances", ['amount_minor' => 0])->assertStatus(422);
});

it('corrects a wrong remittance with a reversal and never edits the original', function () {
    deliveredCash($this->courier, 110000);
    Sanctum::actingAs($this->operator);

    $id = $this->postJson("/api/v1/admin/couriers/{$this->courier->id}/cash-remittances", ['amount_minor' => 110000])->json('data.id');
    $this->postJson("/api/v1/admin/cash-remittances/{$id}/reverse", ['reason' => 'Valor registado por engano'])->assertCreated();
    $this->postJson("/api/v1/admin/cash-remittances/{$id}/reverse", ['reason' => 'Outra vez'])
        ->assertStatus(409)->assertJsonPath('error.code', 'remittance_already_reversed');

    expect(CashRemittance::query()->count())->toBe(2);

    $this->getJson("/api/v1/admin/couriers/{$this->courier->id}/cash")->assertJsonPath('data.held_minor', 110000);
});

it('cannot update or delete remittances, even in SQL', function () {
    deliveredCash($this->courier, 110000);
    $row = app(App\Services\Delivery\CashControlService::class)->remit($this->operator, $this->courier, 1000, null);

    expect(fn () => DB::table('cash_remittances')->where('id', $row->id)->update(['amount_minor' => 1]))->toThrow(QueryException::class);
});

it('stops cash offers over the limit but still allows electronic ones', function () {
    config(['delivery.cash_limit_minor' => 200000]);
    CourierPresence::query()->create(['user_id' => $this->courier->id, 'is_online' => true, 'online_since' => now()]);
    deliveredCash($this->courier, 150000);

    $cash = Delivery::factory()->create(['order_id' => Order::factory()->create([
        'payment_method' => PaymentMethod::Cash, 'items_subtotal_minor' => 90000, 'delivery_fee_minor' => 10000, 'total_minor' => 100000, 'courier_amount_minor' => 8000,
    ])->id]);
    $electronic = Delivery::factory()->create(['order_id' => Order::factory()->create(['payment_method' => PaymentMethod::Mpesa])->id]);

    Sanctum::actingAs($this->operator);
    $this->postJson("/api/v1/admin/deliveries/{$cash->id}/offer", ['courier_id' => $this->courier->id])
        ->assertStatus(422)->assertJsonPath('error.code', 'cash_limit_reached');
    $this->postJson("/api/v1/admin/deliveries/{$electronic->id}/offer", ['courier_id' => $this->courier->id])->assertCreated();
});

it('has no limit while none is configured', function () {
    config(['delivery.cash_limit_minor' => null]);
    CourierPresence::query()->create(['user_id' => $this->courier->id, 'is_online' => true, 'online_since' => now()]);
    deliveredCash($this->courier, 99999999);
    $delivery = Delivery::factory()->create(['order_id' => Order::factory()->create(['payment_method' => PaymentMethod::Cash])->id]);

    Sanctum::actingAs($this->operator);
    $this->postJson("/api/v1/admin/deliveries/{$delivery->id}/offer", ['courier_id' => $this->courier->id])->assertCreated();
});

it('is only for people with the cash permission', function () {
    Sanctum::actingAs($this->courier);
    $this->getJson("/api/v1/admin/couriers/{$this->courier->id}/cash")->assertForbidden();
    $this->postJson("/api/v1/admin/couriers/{$this->courier->id}/cash-remittances", ['amount_minor' => 1])->assertForbidden();
});
