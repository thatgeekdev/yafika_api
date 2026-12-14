<?php

namespace App\Enums;

/**
 * Configurações que a equipa muda no painel, sem novo deploy. Cada uma tem um valor
 * por omissão no ficheiro de configuração; uma linha em platform_settings sobrepõe-no.
 * Valores comerciais não têm valor por omissão inventado: ficam vazios até serem decididos.
 */
enum SettingKey: string
{
    case StoreAcceptTimeoutMinutes = 'order.store_accept_timeout_minutes';
    case PaymentTimeoutMinutes = 'order.payment_timeout_minutes';
    case LateAfterMinutes = 'order.late_after_minutes';
    case OfferTtlSeconds = 'delivery.offer_ttl_seconds';
    case CashLimitMinor = 'delivery.cash_limit_minor';

    /** Chave do valor por omissão em config/. */
    public function configKey(): string
    {
        return match ($this) {
            self::StoreAcceptTimeoutMinutes => 'delivery.store_accept_timeout_minutes',
            self::PaymentTimeoutMinutes => 'delivery.payment_timeout_minutes',
            self::LateAfterMinutes => 'operations.late_after_minutes',
            self::OfferTtlSeconds => 'delivery.offer_ttl_seconds',
            self::CashLimitMinor => 'delivery.cash_limit_minor',
        };
    }

    /** Pode ficar sem valor (a regra deixa de se aplicar)? */
    public function nullable(): bool
    {
        return $this !== self::OfferTtlSeconds;
    }

    public function min(): int
    {
        return match ($this) {
            self::OfferTtlSeconds => 10,
            self::CashLimitMinor => 0,
            default => 1,
        };
    }

    public function max(): int
    {
        return match ($this) {
            self::OfferTtlSeconds => 600,
            self::CashLimitMinor => 100_000_000_00,
            default => 1440,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::StoreAcceptTimeoutMinutes => 'Prazo para a loja aceitar (minutos)',
            self::PaymentTimeoutMinutes => 'Prazo para pagar (minutos)',
            self::LateAfterMinutes => 'Pedido parado é atrasado ao fim de (minutos)',
            self::OfferTtlSeconds => 'Tempo de resposta à oferta (segundos)',
            self::CashLimitMinor => 'Limite de numerário por entregador (centavos)',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $k): string => $k->value, self::cases());
    }
}
