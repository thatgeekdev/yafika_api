<?php

namespace App\Enums;

/**
 * Do que o cliente se queixa num pedido.
 */
enum TicketCategory: string
{
    case MissingItem = 'missing_item';
    case WrongItem = 'wrong_item';
    case Late = 'late';
    case Quality = 'quality';
    case Courier = 'courier';
    case Payment = 'payment';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
