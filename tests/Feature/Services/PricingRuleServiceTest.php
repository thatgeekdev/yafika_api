<?php

use App\Enums\RoleName;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\DeliveryPricingRule;
use App\Models\User;
use App\Services\Delivery\PricingRuleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @return array<string, int>
 */
function ruleValues(array $overrides = []): array
{
    return array_merge([
        'base_fee_minor' => 10000, 'per_km_minor' => 2000, 'distance_factor_bps' => 13000,
        'min_fee_minor' => 15000, 'max_fee_minor' => 50000, 'courier_share_bps' => 8000,
    ], $overrides);
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole(RoleName::Admin->value);
    $this->service = app(PricingRuleService::class);
});

it('has no active rule until one is published', function () {
    expect($this->service->activeAt())->toBeNull();

    $this->service->createDraft(ruleValues(), $this->admin);

    expect($this->service->activeAt())->toBeNull();
});

it('creates drafts with consecutive versions and an audit entry', function () {
    $one = $this->service->createDraft(ruleValues(), $this->admin);
    $two = $this->service->createDraft(ruleValues(['base_fee_minor' => 12000]), $this->admin);

    expect($one->version)->toBe(1)
        ->and($two->version)->toBe(2)
        ->and($two->status->value)->toBe('draft')
        ->and($two->created_by)->toBe($this->admin->id)
        ->and(AuditLog::query()->where('action', 'pricing_rule.draft_created')->count())->toBe(2);
});

it('publishes a draft and makes it the active rule', function () {
    $rule = $this->service->createDraft(ruleValues(), $this->admin);

    $this->service->publish($rule, $this->admin);

    expect($this->service->activeAt()?->id)->toBe($rule->id)
        ->and($rule->fresh()->published_by)->toBe($this->admin->id)
        ->and(AuditLog::query()->where('action', 'pricing_rule.published')->exists())->toBeTrue();
});

it('uses the newest started rule and keeps the previous one for the past', function () {
    $this->travelTo(Carbon::parse('2026-12-15 10:00:00', 'UTC'));

    $old = $this->service->createDraft(ruleValues(), $this->admin);
    $this->service->publish($old, $this->admin);

    $this->travelTo(Carbon::parse('2026-12-20 10:00:00', 'UTC'));

    $new = $this->service->createDraft(ruleValues(['base_fee_minor' => 12000]), $this->admin);
    $this->service->publish($new, $this->admin);

    expect($this->service->activeAt()?->id)->toBe($new->id)
        ->and($this->service->activeAt(Carbon::parse('2026-12-16 00:00:00', 'UTC'))?->id)->toBe($old->id)
        ->and($this->service->activeAt(Carbon::parse('2026-12-01 00:00:00', 'UTC')))->toBeNull();
});

it('schedules a rule for the future without affecting the current one', function () {
    $current = $this->service->publish($this->service->createDraft(ruleValues(), $this->admin), $this->admin);
    $future = $this->service->publish(
        $this->service->createDraft(ruleValues(['base_fee_minor' => 99000]), $this->admin),
        $this->admin,
        now()->addDays(3),
    );

    expect($this->service->activeAt()?->id)->toBe($current->id)
        ->and($this->service->activeAt(now()->addDays(4))?->id)->toBe($future->id);
});

it('refuses to publish a rule starting before the last published one', function () {
    $this->service->publish($this->service->createDraft(ruleValues(), $this->admin), $this->admin, now()->addDay());
    $second = $this->service->createDraft(ruleValues(), $this->admin);

    expect(fn () => $this->service->publish($second, $this->admin, now()))
        ->toThrow(ApiException::class);

    expect($second->fresh()->status->value)->toBe('draft');
});

it('lets a draft be edited and deleted', function () {
    $draft = $this->service->createDraft(ruleValues(), $this->admin);

    $this->service->updateDraft($draft, ['per_km_minor' => 2500], $this->admin);
    expect($draft->fresh()->per_km_minor)->toBe(2500);

    $this->service->deleteDraft($draft, $this->admin);
    expect(DeliveryPricingRule::query()->count())->toBe(0);
});

it('ignores fields outside the value list when saving a draft', function () {
    $draft = $this->service->createDraft(ruleValues() + ['status' => 'published', 'version' => 99, 'valid_from' => now()], $this->admin);

    expect($draft->status->value)->toBe('draft')
        ->and($draft->version)->toBe(1)
        ->and($draft->valid_from)->toBeNull();
});

it('never edits or deletes a published rule, in the service or in the database', function () {
    $rule = $this->service->publish($this->service->createDraft(ruleValues(), $this->admin), $this->admin);

    expect(fn () => $this->service->updateDraft($rule, ['base_fee_minor' => 1], $this->admin))->toThrow(ApiException::class)
        ->and(fn () => $this->service->deleteDraft($rule, $this->admin))->toThrow(ApiException::class)
        ->and(fn () => $this->service->publish($rule, $this->admin))->toThrow(ApiException::class);

    // Mesmo saltando o serviço, a base de dados recusa.
    expect(fn () => DB::transaction(fn () => DB::table('delivery_pricing_rules')->where('id', $rule->id)->update(['base_fee_minor' => 1])))
        ->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('delivery_pricing_rules')->where('id', $rule->id)->delete()))
        ->toThrow(QueryException::class);

    expect($rule->fresh()->base_fee_minor)->toBe(10000);
});

it('starts a new draft from the active rule', function () {
    $active = $this->service->publish($this->service->createDraft(ruleValues(['base_fee_minor' => 11000]), $this->admin), $this->admin);

    $draft = $this->service->draftFromActive($this->admin);

    expect($draft->id)->not->toBe($active->id)
        ->and($draft->base_fee_minor)->toBe(11000)
        ->and($draft->version)->toBe(2);
});

it('refuses impossible values in the database', function (array $override) {
    expect(fn () => DB::transaction(fn () => $this->service->createDraft(ruleValues($override), $this->admin)))
        ->toThrow(QueryException::class);
})->with([
    'mínimo acima do máximo' => [['min_fee_minor' => 60000]],
    'factor abaixo de 1' => [['distance_factor_bps' => 9000]],
    'factor absurdo' => [['distance_factor_bps' => 60000]],
    'parte do entregador acima de 100 %' => [['courier_share_bps' => 10001]],
]);

it('only admins may manage pricing', function () {
    $operator = User::factory()->create()->assignRole(RoleName::Operador->value);

    expect($this->admin->can('pricing.manage'))->toBeTrue()
        ->and($operator->can('pricing.manage'))->toBeFalse();
});
