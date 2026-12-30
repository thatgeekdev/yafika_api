<?php

namespace App\Enums;

/**
 * Estado da entrega, separado do estado do pedido.
 *
 *   unassigned ─ oferecer ─► offered ─ aceitar ─► assigned ─► at_store ─► picked_up ─► at_destination ─► delivered
 *       ▲                       │                     │                                        └──────────► failed
 *       └── recusa / expira ────┘                     └── reatribuir (operador) ──► unassigned
 *   (qualquer estado não terminado ─► cancelled, quando o pedido é cancelado)
 */
enum DeliveryStatus: string
{
    case Unassigned = 'unassigned';
    case Offered = 'offered';
    case Assigned = 'assigned';
    case AtStore = 'at_store';
    case PickedUp = 'picked_up';
    case AtDestination = 'at_destination';
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    /** O entregador já tem esta entrega. */
    public function isActiveForCourier(): bool
    {
        return in_array($this, [self::Assigned, self::AtStore, self::PickedUp, self::AtDestination], true);
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Delivered, self::Failed, self::Cancelled], true);
    }

    /**
     * @return list<string>
     */
    public static function activeValues(): array
    {
        return [self::Assigned->value, self::AtStore->value, self::PickedUp->value, self::AtDestination->value];
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $s): string => $s->value, self::cases());
    }
}
