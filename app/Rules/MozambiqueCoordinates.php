<?php

namespace App\Rules;

/**
 * Limites aproximados de Moçambique. Apanha latitude e longitude trocadas,
 * zeros e pontos noutro país; não substitui a verificação de zona de cobertura.
 */
final class MozambiqueCoordinates
{
    public const MIN_LATITUDE = -26.9;

    public const MAX_LATITUDE = -10.4;

    public const MIN_LONGITUDE = 30.2;

    public const MAX_LONGITUDE = 41.0;

    public static function contains(float $latitude, float $longitude): bool
    {
        return $latitude >= self::MIN_LATITUDE && $latitude <= self::MAX_LATITUDE
            && $longitude >= self::MIN_LONGITUDE && $longitude <= self::MAX_LONGITUDE;
    }
}
