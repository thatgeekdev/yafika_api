<?php

namespace App\Enums;

/**
 * Lifecycle of an account.
 *
 * - pending:   created but waiting for approval (couriers, partners).
 * - active:    can use the platform.
 * - suspended: blocked by the Yafika team; every API call is refused.
 */
enum UserStatus: string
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
