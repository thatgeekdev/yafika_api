<?php

namespace App\Enums;

/**
 * Papel de uma pessoa dentro de uma loja. O papel global "parceiro" diz que
 * a conta pertence a um parceiro; este diz o que pode fazer em cada loja.
 */
enum StoreMemberRole: string
{
    case Owner = 'owner';
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Dono',
            self::Staff => 'Funcionário',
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
