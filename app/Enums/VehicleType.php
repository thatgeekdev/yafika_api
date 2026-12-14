<?php

namespace App\Enums;

/**
 * Veículo do entregador. A bicicleta não tem matrícula.
 */
enum VehicleType: string
{
    case Motorcycle = 'mota';
    case Bicycle = 'bicicleta';
    case Car = 'carro';

    public function needsPlate(): bool
    {
        return $this !== self::Bicycle;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
