<?php

namespace App\Services\Delivery;

use App\Enums\DeliveryStatus;

/**
 * Transições permitidas da entrega. Só descreve regras; quem aplica (com
 * bloqueio e datas) é o DeliveryService, e quem pode pedir cada passo é decidido
 * nos endpoints (entregador, operador) e nos serviços de oferta e progresso.
 *
 *   unassigned ─► offered ─► assigned ─► at_store ─► picked_up ─► at_destination ─► delivered
 *        ▲            │          │            │                          └────────► failed
 *        └────────────┴──────────┴────────────┘ (recusa, expiração ou reatribuição)
 *   qualquer estado não terminado ─► cancelled (pedido cancelado)
 */
final class DeliveryStateMachine
{
    /**
     * @var array<string, list<string>>
     */
    private const TRANSITIONS = [
        'unassigned' => ['offered', 'cancelled'],
        'offered' => ['assigned', 'unassigned', 'cancelled'],
        'assigned' => ['at_store', 'unassigned', 'cancelled'],
        'at_store' => ['picked_up', 'unassigned', 'cancelled'],
        'picked_up' => ['at_destination', 'failed', 'cancelled'],
        'at_destination' => ['delivered', 'failed', 'cancelled'],
    ];

    public function canMove(DeliveryStatus $from, DeliveryStatus $to): bool
    {
        return in_array($to->value, self::TRANSITIONS[$from->value] ?? [], true);
    }

    /**
     * @return list<DeliveryStatus>
     */
    public function next(DeliveryStatus $from): array
    {
        return array_map(
            static fn (string $s): DeliveryStatus => DeliveryStatus::from($s),
            self::TRANSITIONS[$from->value] ?? [],
        );
    }
}
