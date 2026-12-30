<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Produto de uma loja. O preço é em centavos inteiros e o servidor é a única
 * autoridade sobre ele: pedidos guardam uma cópia do preço no momento da compra.
 *
 * @property int $id
 * @property int $store_id
 * @property int|null $store_category_id
 * @property string $name
 * @property string|null $description
 * @property int $price_minor
 * @property string $currency
 * @property string|null $image_path
 * @property bool $is_available
 * @property int $sort_order
 */
#[Fillable([
    'store_id', 'store_category_id', 'name', 'description', 'price_minor',
    'currency', 'image_path', 'is_available', 'sort_order',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_minor' => 'integer',
            'is_available' => 'boolean',
        ];
    }

    /**
     * Produtos das lojas de que a conta é membro.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeManagedBy(Builder $query, User $user): void
    {
        $query->whereIn('store_id', StoreMember::query()->where('user_id', $user->id)->select('store_id'));
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return BelongsTo<StoreCategory, $this>
     */
    public function storeCategory(): BelongsTo
    {
        return $this->belongsTo(StoreCategory::class);
    }

    /**
     * @return HasMany<OptionGroup, $this>
     */
    public function optionGroups(): HasMany
    {
        return $this->hasMany(OptionGroup::class)->orderBy('sort_order')->orderBy('id');
    }
}
