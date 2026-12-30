<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Mpesa = 'mpesa';
    /** Pagamento directo: produtos à loja (M-Pesa, confirmado por ela) e entrega em numerário ao entregador. */
    case Direct = 'direct';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $method): string => $method->value, self::cases());
    }
}
