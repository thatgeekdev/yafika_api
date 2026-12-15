<?php

namespace App\Http\Resources;

use App\Models\Store;
use App\Services\Stores\StoreAvailability;
use App\Support\MediaUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A loja como o cliente a vê. Nunca inclui dados do parceiro (comissão, NUIT)
 * nem dos membros.
 *
 * @mixin Store
 */
class StoreResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $availability = app(StoreAvailability::class);
        $isOpen = $availability->isOpenAt($this->resource);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'address_line' => $this->address_line,
            'latitude' => $this->latitude === null ? null : (float) $this->latitude,
            'longitude' => $this->longitude === null ? null : (float) $this->longitude,
            'phone' => $this->phone,
            'logo_url' => MediaUrl::public($this->logo_path),
            'is_open' => $isOpen,
            'is_paused' => $this->is_paused,
            'accepting_orders' => $isOpen && ! $this->is_paused,
            // Média com uma casa decimal; nulo enquanto ninguém avaliou.
            'rating_average' => (int) $this->resource->getAttribute('rating_count') > 0 ? round((float) $this->resource->getAttribute('rating_avg'), 1) : null,
            'rating_count' => (int) $this->resource->getAttribute('rating_count'),
            'categories' => CategoryResource::collection($this->whenLoaded('categories'))->resolve($request),
            'hours' => $this->whenLoaded('hours', fn () => $this->hours
                ->sortBy(['day_of_week', 'opens_at'])
                ->map(fn ($hour) => [
                    'day_of_week' => $hour->day_of_week,
                    'opens_at' => substr($hour->opens_at, 0, 5),
                    'closes_at' => substr($hour->closes_at, 0, 5),
                ])->values()->all()),
        ];
    }
}
