<?php

namespace App\Support\Geo;

/**
 * Distância em linha recta (Haversine) entre dois pontos, em metros.
 */
final class Distance
{
    public const EARTH_RADIUS_M = 6371008.8;

    public static function metres(float $latA, float $lngA, float $latB, float $lngB): float
    {
        $phiA = deg2rad($latA);
        $phiB = deg2rad($latB);
        $deltaPhi = deg2rad($latB - $latA);
        $deltaLambda = deg2rad($lngB - $lngA);

        $a = sin($deltaPhi / 2) ** 2 + cos($phiA) * cos($phiB) * sin($deltaLambda / 2) ** 2;

        return 2 * self::EARTH_RADIUS_M * asin(min(1.0, sqrt($a)));
    }
}
