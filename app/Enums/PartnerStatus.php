<?php

namespace App\Enums;

/**
 * Estado comercial do parceiro (empresa). Um parceiro suspenso não aparece
 * na app, mesmo que as suas lojas estejam publicadas.
 */
enum PartnerStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendente',
            self::Active => 'Activo',
            self::Suspended => 'Suspenso',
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
