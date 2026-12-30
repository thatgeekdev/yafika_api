<?php

namespace App\Models;

use App\Enums\PricingRuleStatus;
use Carbon\CarbonInterface;
use Database\Factories\DeliveryPricingRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Uma versão da tarifa de entrega. Valores em centavos e pontos-base
 * (10000 = 100 %), nunca em decimais.
 *
 * @property int $id
 * @property int $version
 * @property PricingRuleStatus $status
 * @property string $currency
 * @property int $base_fee_minor
 * @property int $per_km_minor
 * @property int $distance_factor_bps
 * @property int $min_fee_minor
 * @property int $max_fee_minor
 * @property int $courier_share_bps
 * @property CarbonInterface|null $valid_from
 * @property CarbonInterface|null $published_at
 * @property int|null $created_by
 * @property int|null $published_by
 * @property string|null $notes
 */
#[Fillable([
    'version', 'status', 'currency', 'base_fee_minor', 'per_km_minor', 'distance_factor_bps',
    'min_fee_minor', 'max_fee_minor', 'courier_share_bps', 'valid_from', 'published_at',
    'created_by', 'published_by', 'notes',
])]
class DeliveryPricingRule extends Model
{
    /** @use HasFactory<DeliveryPricingRuleFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PricingRuleStatus::class,
            'valid_from' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
        ];
    }

    public function isPublished(): bool
    {
        return $this->status === PricingRuleStatus::Published;
    }
}
