<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $kind
 * @property CarbonInterface $period_start
 * @property CarbonInterface $period_end
 * @property string $status
 * @property string $currency
 * @property int $generated_by
 * @property CarbonInterface $generated_at
 * @property int|null $paid_by
 * @property CarbonInterface|null $paid_at
 * @property string|null $payment_reference
 */
class SettlementBatch extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'immutable_date',
            'period_end' => 'immutable_date',
            'generated_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<SettlementLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SettlementLine::class, 'batch_id');
    }
}
