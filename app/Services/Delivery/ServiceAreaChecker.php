<?php

namespace App\Services\Delivery;

use App\Models\ServiceZone;
use App\Models\Store;
use App\Support\Geo\Distance;

/**
 * Responde se uma loja entrega num ponto: o ponto tem de estar dentro de uma
 * zona activa da cidade da loja e, se a loja tiver raio máximo, a distância em
 * linha recta não o pode exceder (o raio é inclusivo).
 */
class ServiceAreaChecker
{
    public const OK = 'ok';

    public const OUTSIDE_ZONE = 'outside_zone';

    public const OUTSIDE_RADIUS = 'outside_radius';

    public const STORE_WITHOUT_LOCATION = 'store_without_location';

    /**
     * @return self::OK|self::OUTSIDE_ZONE|self::OUTSIDE_RADIUS|self::STORE_WITHOUT_LOCATION
     */
    public function check(Store $store, float $latitude, float $longitude): string
    {
        if (! $this->insideActiveZone($store->city_id, $latitude, $longitude)) {
            return self::OUTSIDE_ZONE;
        }

        if ($store->max_delivery_radius_m !== null) {
            if ($store->latitude === null || $store->longitude === null) {
                return self::STORE_WITHOUT_LOCATION;
            }

            $metres = Distance::metres((float) $store->latitude, (float) $store->longitude, $latitude, $longitude);

            if ($metres > $store->max_delivery_radius_m) {
                return self::OUTSIDE_RADIUS;
            }
        }

        return self::OK;
    }

    public function covers(Store $store, float $latitude, float $longitude): bool
    {
        return $this->check($store, $latitude, $longitude) === self::OK;
    }

    private function insideActiveZone(int $cityId, float $latitude, float $longitude): bool
    {
        return ServiceZone::query()
            ->active()
            ->where('city_id', $cityId)
            ->get()
            ->contains(fn (ServiceZone $zone) => $zone->contains($latitude, $longitude));
    }
}
