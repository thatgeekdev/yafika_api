<?php

use App\Enums\OrderStatus;
use App\Enums\RoleName;
use App\Enums\SettingKey;
use App\Models\AuditLog;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\PlatformSettingChange;
use App\Models\User;
use App\Services\Admin\PlatformSettings;
use App\Services\Orders\OrderExpirationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole(RoleName::Admin->value);
    Sanctum::actingAs($this->admin);
});

it('lists every setting with its default and whether it was changed', function () {
    config(['delivery.offer_ttl_seconds' => 60]);

    $rows = collect($this->getJson('/api/v1/admin/settings')->assertOk()->json('data'));

    expect($rows)->toHaveCount(count(SettingKey::cases()));

    $ttl = $rows->firstWhere('key', 'delivery.offer_ttl_seconds');
    expect($ttl['value'])->toBe(60)->and($ttl['default'])->toBe(60)->and($ttl['customised'])->toBeFalse();
});

it('changes a value with effect on the next read, and keeps the history', function () {
    $this->putJson('/api/v1/admin/settings/delivery.offer_ttl_seconds', ['value' => 90, 'reason' => 'Ruas com mais trânsito'])
        ->assertOk()->assertJsonPath('data.value', 90)->assertJsonPath('data.customised', true);

    expect(app(PlatformSettings::class)->int(SettingKey::OfferTtlSeconds))->toBe(90);

    $this->putJson('/api/v1/admin/settings/delivery.offer_ttl_seconds', ['value' => 45])->assertOk();

    $history = $this->getJson('/api/v1/admin/settings/delivery.offer_ttl_seconds/history')->assertOk()->json('data');

    expect($history)->toHaveCount(2)
        ->and($history[0]['old_value'])->toBe(90)->and($history[0]['new_value'])->toBe(45)
        ->and($history[1]['old_value'])->toBe(60)->and($history[1]['reason'])->toBe('Ruas com mais trânsito')
        ->and($history[1]['changed_by'])->toBe($this->admin->id)
        ->and(AuditLog::query()->where('action', 'setting.changed')->count())->toBe(2);
});

it('does not record a change when nothing changed', function () {
    $this->putJson('/api/v1/admin/settings/delivery.offer_ttl_seconds', ['value' => 90])->assertOk();
    $this->putJson('/api/v1/admin/settings/delivery.offer_ttl_seconds', ['value' => 90])->assertOk();

    expect(PlatformSettingChange::query()->count())->toBe(1);
});

it('refuses out-of-range values, and empty ones where a value is required', function () {
    $this->putJson('/api/v1/admin/settings/delivery.offer_ttl_seconds', ['value' => 5])
        ->assertStatus(422)->assertJsonPath('error.code', 'setting_out_of_range')->assertJsonPath('error.details.min', 10);
    $this->putJson('/api/v1/admin/settings/delivery.offer_ttl_seconds', ['value' => null])
        ->assertStatus(422)->assertJsonPath('error.code', 'setting_required');
    $this->putJson('/api/v1/admin/settings/order.late_after_minutes', ['value' => 'abc'])->assertStatus(422);
    $this->putJson('/api/v1/admin/settings/order.late_after_minutes')->assertStatus(422);
    $this->putJson('/api/v1/admin/settings/no.such.key', ['value' => 1])->assertNotFound();

    expect(PlatformSettingChange::query()->count())->toBe(0);
});

it('can clear an optional value so the rule stops applying', function () {
    config(['delivery.cash_limit_minor' => 200000]);

    $this->putJson('/api/v1/admin/settings/delivery.cash_limit_minor', ['value' => null])->assertOk()->assertJsonPath('data.value', null);

    expect(app(PlatformSettings::class)->int(SettingKey::CashLimitMinor))->toBeNull();
});

it('is for administrators only', function () {
    foreach ([User::factory()->create()->assignRole(RoleName::Operador->value), approvedCourier()] as $user) {
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/admin/settings')->assertForbidden();
        $this->putJson('/api/v1/admin/settings/delivery.offer_ttl_seconds', ['value' => 30])->assertForbidden();
        $this->getJson('/api/v1/admin/settings/delivery.offer_ttl_seconds/history')->assertForbidden();
    }
});

it('never lets the history be edited, even in SQL', function () {
    $this->putJson('/api/v1/admin/settings/delivery.offer_ttl_seconds', ['value' => 90]);

    expect(fn () => DB::table('platform_setting_changes')->update(['reason' => 'x']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('platform_setting_changes')->delete())->toThrow(QueryException::class);
});

it('changes the store accept timeout without a deploy', function () {
    config(['delivery.store_accept_timeout_minutes' => null]);
    $order = Order::factory()->create(['status' => OrderStatus::PendingPartner, 'placed_at' => now()->subMinutes(20)]);

    expect(app(OrderExpirationService::class)->run()['store'])->toBe(0);

    $this->putJson('/api/v1/admin/settings/order.store_accept_timeout_minutes', ['value' => 10])->assertOk();

    expect(app(OrderExpirationService::class)->run()['store'])->toBe(1)
        ->and($order->fresh()->status)->toBe(OrderStatus::Cancelled);
});

it('changes the offer time without a deploy', function () {
    $courier = approvedCourier();
    CourierPresence::query()->create(['user_id' => $courier->id, 'is_online' => true, 'online_since' => now()]);
    $this->putJson('/api/v1/admin/settings/delivery.offer_ttl_seconds', ['value' => 120])->assertOk();
    $delivery = Delivery::factory()->create();

    $this->travelTo(now()->startOfSecond());
    $this->postJson("/api/v1/admin/deliveries/{$delivery->id}/offer", ['courier_id' => $courier->id])
        ->assertCreated()->assertJsonPath('data.expires_at', now()->addSeconds(120)->toIso8601String());
});
