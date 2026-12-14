<?php

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Models\Delivery;
use App\Models\Order;
use App\Services\Ledger\LedgerPostingService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

function deliveredOrderFor(App\Models\User $courier, int $amount, ?CarbonImmutable $at = null): Order
{
    $order = Order::factory()->create([
        'status' => OrderStatus::Completed,
        'items_subtotal_minor' => 100000, 'delivery_fee_minor' => 10000, 'total_minor' => 110000,
        'courier_amount_minor' => $amount, 'commission_bps' => 1000, 'commission_minor' => 10000, 'store_amount_minor' => 90000,
    ]);
    Delivery::factory()->assignedTo($courier)->create(['order_id' => $order->id, 'status' => DeliveryStatus::Delivered, 'delivered_at' => now()]);
    app(LedgerPostingService::class)->postOrderCompleted($order, $courier->id);

    if ($at !== null) {
        DB::statement('SET LOCAL session_replication_role = replica');
        DB::table('ledger_entries')->where('order_id', $order->id)->update(['created_at' => $at]);
        DB::statement('SET LOCAL session_replication_role = DEFAULT');
    }

    return $order;
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->courier = approvedCourier();
    Sanctum::actingAs($this->courier);
});

it('sums today and the week from the ledger, per day', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00', 'Africa/Maputo')); // quarta-feira

    deliveredOrderFor($this->courier, 8000);
    deliveredOrderFor($this->courier, 7000);
    deliveredOrderFor($this->courier, 6000, CarbonImmutable::parse('2026-12-15 09:00:00', 'Africa/Maputo')->utc());
    deliveredOrderFor($this->courier, 5000, CarbonImmutable::parse('2026-12-13 09:00:00', 'Africa/Maputo')->utc()); // domingo: semana anterior
    deliveredOrderFor(approvedCourier(), 9999); // de outro entregador

    $data = $this->getJson('/api/v1/courier/earnings?days=7')->assertOk()->json('data');

    expect($data['today_minor'])->toBe(15000)
        ->and($data['week_minor'])->toBe(21000)
        ->and($data['days'])->toHaveCount(7)
        ->and($data['days'][0])->toMatchArray(['date' => '2026-12-16', 'deliveries' => 2, 'amount_minor' => 15000])
        ->and($data['days'][1])->toMatchArray(['date' => '2026-12-15', 'deliveries' => 1, 'amount_minor' => 6000])
        ->and($data['days'][3])->toMatchArray(['date' => '2026-12-13', 'deliveries' => 1, 'amount_minor' => 5000]);
});

it('uses Maputo time for the day boundary', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 01:00:00', 'Africa/Maputo')); // 23:00 UTC do dia 15

    deliveredOrderFor($this->courier, 4000);

    $data = $this->getJson('/api/v1/courier/earnings?days=2')->assertOk()->json('data');

    expect($data['days'][0]['date'])->toBe('2026-12-16')->and($data['days'][0]['amount_minor'])->toBe(4000)
        ->and($data['days'][1]['amount_minor'])->toBe(0);
});

it('subtracts a reversed order', function () {
    $order = deliveredOrderFor($this->courier, 8000);
    app(LedgerPostingService::class)->reverseOrder($order, 'Reembolso');

    expect($this->getJson('/api/v1/courier/earnings')->json('data.today_minor'))->toBe(0);
});

it('is empty for a new courier and validates the range', function () {
    $this->getJson('/api/v1/courier/earnings')->assertOk()->assertJsonPath('data.week_minor', 0)->assertJsonCount(14, 'data.days');
    $this->getJson('/api/v1/courier/earnings?days=0')->assertStatus(422);
    $this->getJson('/api/v1/courier/earnings?days=61')->assertStatus(422);
});
