<?php

use App\Models\DeliveryPricingRule;
use App\Models\DeliveryQuote;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('refuses negative amounts in pricing rules', function (string $column) {
    expect(fn () => DB::transaction(fn () => DeliveryPricingRule::factory()->create([$column => -1])))
        ->toThrow(QueryException::class);
})->with(['base_fee_minor', 'per_km_minor', 'min_fee_minor']);

it('refuses negative amounts in quotes', function () {
    expect(fn () => DB::transaction(fn () => DeliveryQuote::factory()->create([
        'items_subtotal_minor' => -10, 'delivery_fee_minor' => 10, 'total_minor' => 0,
    ])))->toThrow(QueryException::class);
});
