<?php

namespace App\Models;

use Database\Factories\StoreHourExceptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um dia fora do normal: loja fechada (feriado) ou com horário especial.
 * Substitui o horário semanal desse dia.
 *
 * @property int $id
 * @property int $store_id
 * @property \Illuminate\Support\Carbon $date
 * @property bool $is_closed
 * @property string|null $opens_at
 * @property string|null $closes_at
 * @property string|null $reason
 */
#[Fillable(['store_id', 'date', 'is_closed', 'opens_at', 'closes_at', 'reason'])]
class StoreHourException extends Model
{
    /** @use HasFactory<StoreHourExceptionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'is_closed' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
