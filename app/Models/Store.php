<?php

namespace App\Models;

use Database\Factories\StoreFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Loja de um parceiro. Só aparece na app se estiver publicada e o parceiro
 * estiver activo; "pausada" é o interruptor do parceiro para parar pedidos.
 *
 * @property int $id
 * @property int $partner_id
 * @property int $city_id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string $address_line
 * @property string|null $latitude
 * @property string|null $longitude
 * @property int|null $max_delivery_radius_m Raio máximo de entrega (metros); nulo = só a zona limita
 * @property string|null $phone E.164
 * @property string|null $mpesa_number Número M-Pesa onde a loja recebe os produtos (E.164)
 * @property string|null $mpesa_holder Nome na conta M-Pesa
 * @property string|null $logo_path
 * @property bool $is_published
 * @property bool $is_paused
 */
#[Fillable([
    'partner_id', 'city_id', 'name', 'slug', 'description', 'address_line',
    'latitude', 'longitude', 'max_delivery_radius_m', 'phone', 'mpesa_number', 'mpesa_holder', 'logo_path', 'is_published', 'is_paused',
])]
class Store extends Model
{
    /** @use HasFactory<StoreFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'is_paused' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * @return BelongsToMany<Category, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class)->orderBy('categories.sort_order');
    }

    /**
     * @return HasMany<StoreCategory, $this>
     */
    public function menuSections(): HasMany
    {
        return $this->hasMany(StoreCategory::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * @return HasMany<StoreHour, $this>
     */
    public function hours(): HasMany
    {
        return $this->hasMany(StoreHour::class);
    }

    /**
     * @return HasMany<StoreHourException, $this>
     */
    public function hourExceptions(): HasMany
    {
        return $this->hasMany(StoreHourException::class);
    }

    /**
     * @return HasMany<Rating, $this>
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }

    /**
     * @return HasMany<StoreMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(StoreMember::class);
    }

    /**
     * Lojas que a app pode mostrar: publicadas, de parceiro activo e de cidade activa.
     *
     * @param  Builder<Store>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->where('is_published', true)
            ->whereHas('partner', fn (Builder $partner) => $partner->where('status', 'active'))
            ->whereHas('city', fn (Builder $city) => $city->where('is_active', true));
    }

    /**
     * Lojas de que a conta é membro: a base de qualquer lista de gestão
     * (painel do parceiro), para que ninguém liste lojas alheias.
     *
     * @param  Builder<Store>  $query
     */
    public function scopeManagedBy(Builder $query, User $user): void
    {
        $query->whereIn('id', StoreMember::query()->where('user_id', $user->id)->select('store_id'));
    }

    public function isVisible(): bool
    {
        return $this->is_published
            && $this->partner->isActive()
            && $this->city->is_active;
    }
}
