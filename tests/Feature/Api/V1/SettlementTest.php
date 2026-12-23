<?php

use App\Enums\DeliveryStatus;
use App\Enums\PaymentMethod;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\SettlementBatch;
use App\Models\User;
use App\Services\Ledger\LedgerPostingService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

// Hoje (nos testes) é terça-feira 15/12/2026: a semana de 07 a 13/12 está fechada.
const SETTLED_WEEK = '2026-12-07';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole(RoleName::Admin->value);
    $this->operator = User::factory()->create()->assignRole(RoleName::Operador->value);
    $this->courier = approvedCourier();
    Sanctum::actingAs($this->admin);
});

function postOrderOn(string $day, User $courier, PaymentMethod $method = PaymentMethod::Mpesa): Order
{
    $order = Order::factory()->create([
        'payment_method' => $method,
        'items_subtotal_minor' => 90000, 'delivery_fee_minor' => 10000, 'total_minor' => 100000, 'courier_amount_minor' => 8000,
        'commission_bps' => 1000, 'commission_minor' => 9000, 'store_amount_minor' => 81000,
    ]);
    Delivery::factory()->assignedTo($courier)->create(['order_id' => $order->id, 'status' => DeliveryStatus::Delivered, 'delivered_at' => $day.' 11:00:00']);

    test()->travelTo($day.' 11:00:00');
    app(LedgerPostingService::class)->postOrderCompleted($order, $courier->id);
    test()->travelTo('2026-12-15 10:00:00');

    return $order;
}

it('settles a store week from the ledger and the totals match it', function () {
    $a = postOrderOn('2026-12-08', $this->courier);
    $b = postOrderOn('2026-12-10', $this->courier);

    $response = $this->postJson('/api/v1/admin/settlements', ['kind' => 'store', 'week_start' => SETTLED_WEEK])->assertCreated();

    expect($response->json('data.total_net_minor'))->toBe(162000)
        ->and($response->json('data.lines_detail'))->toHaveCount(2);

    $ledgerCredits = (int) LedgerEntry::query()->where('account_type', 'store')->where('direction', 'credit')->sum('amount_minor');
    expect($response->json('data.total_net_minor'))->toBe($ledgerCredits);

    $line = collect($response->json('data.lines_detail'))->firstWhere('account_id', $a->store_id);
    expect($line['sales_minor'])->toBe(90000)->and($line['commission_minor'])->toBe(9000)->and($line['net_minor'])->toBe(81000);
});

it('ignores movements from other weeks and refuses an empty week', function () {
    postOrderOn('2026-12-01', $this->courier);

    $this->postJson('/api/v1/admin/settlements', ['kind' => 'store', 'week_start' => SETTLED_WEEK])
        ->assertStatus(409)->assertJsonPath('error.code', 'nothing_to_settle');
});

it('never settles the same ledger entry twice', function () {
    postOrderOn('2026-12-08', $this->courier);

    $this->postJson('/api/v1/admin/settlements', ['kind' => 'store', 'week_start' => SETTLED_WEEK])->assertCreated();
    $this->postJson('/api/v1/admin/settlements', ['kind' => 'store', 'week_start' => SETTLED_WEEK])
        ->assertStatus(409)->assertJsonPath('error.code', 'settlement_exists');

    expect(DB::table('settlement_entries')->count())->toBe(1);
});

it('only accepts a finished week that starts on a Monday', function () {
    $this->postJson('/api/v1/admin/settlements', ['kind' => 'store', 'week_start' => '2026-12-08'])
        ->assertStatus(422)->assertJsonPath('error.code', 'invalid_period');
    $this->postJson('/api/v1/admin/settlements', ['kind' => 'store', 'week_start' => now('Africa/Maputo')->startOfWeek()->toDateString()])
        ->assertStatus(422)->assertJsonPath('error.code', 'period_not_finished');
    $this->postJson('/api/v1/admin/settlements', ['kind' => 'other', 'week_start' => SETTLED_WEEK])->assertStatus(422);
});

it('deducts the cash a courier still holds from the courier settlement', function () {
    postOrderOn('2026-12-08', $this->courier, PaymentMethod::Cash);

    $response = $this->postJson('/api/v1/admin/settlements', ['kind' => 'courier', 'week_start' => SETTLED_WEEK])->assertCreated();

    $line = $response->json('data.lines_detail.0');
    // O entregador ganhou 8 000 mas tem 100 000 em numerário: o desconto limita-se ao que lhe é devido.
    expect($line['gross_minor'])->toBe(8000)->and($line['cash_deducted_minor'])->toBe(8000)->and($line['net_minor'])->toBe(0);
});

it('pays the courier in full when he holds no cash', function () {
    postOrderOn('2026-12-08', $this->courier);

    $line = $this->postJson('/api/v1/admin/settlements', ['kind' => 'courier', 'week_start' => SETTLED_WEEK])->assertCreated()->json('data.lines_detail.0');

    expect($line['net_minor'])->toBe(8000)->and($line['cash_deducted_minor'])->toBe(0);
});

it('marks a batch as paid once and then it cannot change', function () {
    postOrderOn('2026-12-08', $this->courier);
    $id = $this->postJson('/api/v1/admin/settlements', ['kind' => 'store', 'week_start' => SETTLED_WEEK])->json('data.id');

    $this->postJson("/api/v1/admin/settlements/{$id}/paid", [])->assertStatus(422);
    $this->postJson("/api/v1/admin/settlements/{$id}/paid", ['reference' => 'TRF-0001'])
        ->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.payment_reference', 'TRF-0001');
    $this->postJson("/api/v1/admin/settlements/{$id}/paid", ['reference' => 'TRF-0002'])
        ->assertStatus(409)->assertJsonPath('error.code', 'settlement_already_paid');

    expect(AuditLog::query()->whereIn('action', ['settlement.generated', 'settlement.paid'])->count())->toBe(2);

    expect(fn () => DB::table('settlement_batches')->where('id', $id)->update(['payment_reference' => 'X']))->toThrow(QueryException::class);
});

it('keeps the lines and the batch immutable in the database', function () {
    postOrderOn('2026-12-08', $this->courier);
    $id = $this->postJson('/api/v1/admin/settlements', ['kind' => 'store', 'week_start' => SETTLED_WEEK])->json('data.id');

    expect(fn () => DB::table('settlement_lines')->where('batch_id', $id)->update(['net_minor' => 1, 'gross_minor' => 1]))->toThrow(QueryException::class);
});

it('exports the batch as a CSV', function () {
    postOrderOn('2026-12-08', $this->courier);
    $id = $this->postJson('/api/v1/admin/settlements', ['kind' => 'store', 'week_start' => SETTLED_WEEK])->json('data.id');

    $response = $this->get("/api/v1/admin/settlements/{$id}/export")->assertOk();
    $csv = (string) $response->getContent();

    expect($response->headers->get('Content-Type'))->toContain('text/csv')
        ->and($csv)->toStartWith("\xEF\xBB\xBF")
        ->and($csv)->toContain('lote,tipo')
        ->and($csv)->toContain('810.00');
});

it('lists the batches and is for administrators only', function () {
    postOrderOn('2026-12-08', $this->courier);
    $this->postJson('/api/v1/admin/settlements', ['kind' => 'store', 'week_start' => SETTLED_WEEK])->assertCreated();

    $this->getJson('/api/v1/admin/settlements?kind=store')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/settlements?kind=courier')->assertOk()->assertJsonCount(0, 'data');

    Sanctum::actingAs($this->operator);
    $this->getJson('/api/v1/admin/settlements')->assertForbidden();
    $this->postJson('/api/v1/admin/settlements', ['kind' => 'store', 'week_start' => SETTLED_WEEK])->assertForbidden();

    expect(SettlementBatch::query()->count())->toBe(1);
});
