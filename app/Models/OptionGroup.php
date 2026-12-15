<?php

namespace App\Models;

use Database\Factories\OptionGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Grupo de opções de um produto (Tamanho, Extras). min_select 1 ou mais
 * torna a escolha obrigatória; max_select limita quantas se podem escolher.
 *
 * @property int $id
 * @property int $product_id
 * @property string $name
 * @property int $min_select
 * @property int $max_select
 * @property int $sort_order
 */
#[Fillable(['product_id', 'name', 'min_select', 'max_select', 'sort_order'])]
class OptionGroup extends Model
{
    /** @use HasFactory<OptionGroupFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return HasMany<Option, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(Option::class)->orderBy('sort_order')->orderBy('id');
    }

    public function isRequired(): bool
    {
        return $this->min_select >= 1;
    }
}
