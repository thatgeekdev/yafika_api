<?php

namespace App\Enums;

/**
 * Aprovação do entregador pela equipa Yafika. Só um entregador aprovado
 * recebe entregas.
 */
enum CourierStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Em análise',
            self::Approved => 'Aprovado',
            self::Rejected => 'Rejeitado',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
