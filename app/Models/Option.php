<?php

namespace App\Models;

use Database\Factories\OptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma opção dentro de um grupo, com o acréscimo de preço em centavos
 * (zero ou mais; nunca desconto).
 *
 * @property int $id
 * @property int $option_group_id
 * @property string $name
 * @property int $price_delta_minor
 * @property bool $is_available
 * @property int $sort_order
 */
#[Fillable(['option_group_id', 'name', 'price_delta_minor', 'is_available', 'sort_order'])]
class Option extends Model
{
    /** @use HasFactory<OptionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_delta_minor' => 'integer',
            'is_available' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<OptionGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(OptionGroup::class, 'option_group_id');
    }
}
