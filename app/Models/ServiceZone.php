<?php

namespace App\Models;

use App\Support\Geo\Polygon;
use Database\Factories\ServiceZoneFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Área onde a Yafika entrega.
 *
 * @property int $id
 * @property int $city_id
 * @property string $name
 * @property array<string, mixed> $polygon
 * @property bool $is_active
 */
#[Fillable(['city_id', 'name', 'polygon', 'is_active'])]
class ServiceZone extends Model
{
    /** @use HasFactory<ServiceZoneFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['polygon' => 'array', 'is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * @param  Builder<ServiceZone>  $query
     * @return Builder<ServiceZone>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function contains(float $latitude, float $longitude): bool
    {
        return Polygon::fromGeoJson($this->polygon)->contains($latitude, $longitude);
    }
}
