<?php

namespace App\Enums;

/**
 * Estado do pedido. O pagamento e a entrega têm máquinas de estado próprias.
 */
enum OrderStatus: string
{
    /** Pagamento electrónico ainda por confirmar; a loja ainda não vê o pedido. */
    case AwaitingPayment = 'awaiting_payment';
    case PendingPartner = 'pending_partner';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Preparing = 'preparing';
    case ReadyForPickup = 'ready_for_pickup';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function isTerminal(): bool
    {
        return in_array($this, [self::Rejected, self::Completed, self::Cancelled], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
