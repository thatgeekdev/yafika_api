<?php

namespace App\Models;

use Database\Factories\StoreHourFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma janela de abertura num dia da semana (1 = segunda … 7 = domingo).
 * Uma loja pode ter várias por dia (almoço e jantar).
 *
 * @property int $id
 * @property int $store_id
 * @property int $day_of_week
 * @property string $opens_at HH:MM:SS, hora local da loja
 * @property string $closes_at HH:MM:SS; menor ou igual a opens_at = fecha no dia seguinte
 */
#[Fillable(['store_id', 'day_of_week', 'opens_at', 'closes_at'])]
class StoreHour extends Model
{
    /** @use HasFactory<StoreHourFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
