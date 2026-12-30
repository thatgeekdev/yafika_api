<?php

namespace App\Enums;

enum DeliveryFailureReason: string
{
    case CustomerAbsent = 'customer_absent';
    case WrongAddress = 'wrong_address';
    case CustomerRefused = 'customer_refused';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $r): string => $r->value, self::cases());
    }
}
