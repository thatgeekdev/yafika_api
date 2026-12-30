<?php

namespace App\Services\Orders;

use App\Enums\OrderActor;
use App\Enums\OrderStatus;

/**
 * Transições permitidas do pedido e quem as pode fazer. Só descreve regras;
 * quem aplica (com bloqueio, histórico e autorização da pessoa) é o
 * OrderTransitionService.
 *
 *   awaiting_payment ─ pago ─► pending_partner ─ aceitar ─► accepted ─► preparing ─► ready_for_pickup ─► completed
 *        │                         │      │                    │            │              │
 *        └─ cancelar / expirar     │      └─ recusar ─► rejected          └── só a administração cancela ──┘
 *                                  └─ cancelar (cliente, antes de a loja aceitar; ou o prazo da loja)
 *
 * D-005: o cliente cancela sem custo até a loja aceitar; depois disso só a
 * administração cancela.
 */
final class OrderStateMachine
{
    /**
     * estado actual → [novo estado → actores que o podem fazer]
     *
     * @var array<string, array<string, list<OrderActor>>>
     */
    private const TRANSITIONS = [
        'awaiting_payment' => [
            'pending_partner' => [OrderActor::System],
            'cancelled' => [OrderActor::Customer, OrderActor::Operator, OrderActor::System],
        ],
        'pending_partner' => [
            'accepted' => [OrderActor::Partner, OrderActor::Operator],
            'rejected' => [OrderActor::Partner, OrderActor::Operator],
            'cancelled' => [OrderActor::Customer, OrderActor::Operator, OrderActor::System],
        ],
        'accepted' => [
            'preparing' => [OrderActor::Partner, OrderActor::Operator],
            'cancelled' => [OrderActor::Operator],
        ],
        'preparing' => [
            'ready_for_pickup' => [OrderActor::Partner, OrderActor::Operator],
            'cancelled' => [OrderActor::Operator],
        ],
        'ready_for_pickup' => [
            'completed' => [OrderActor::System, OrderActor::Operator],
            'cancelled' => [OrderActor::Operator],
        ],
    ];

    /** Transições que exigem um motivo escrito. */
    private const REQUIRE_REASON = ['rejected', 'cancelled'];

    public function isAllowed(OrderStatus $from, OrderStatus $to, OrderActor $actor): bool
    {
        return in_array($actor, self::TRANSITIONS[$from->value][$to->value] ?? [], true);
    }

    /**
     * Existe esta transição para algum actor?
     */
    public function exists(OrderStatus $from, OrderStatus $to): bool
    {
        return isset(self::TRANSITIONS[$from->value][$to->value]);
    }

    public function requiresReason(OrderStatus $to): bool
    {
        return in_array($to->value, self::REQUIRE_REASON, true);
    }

    /**
     * Estados para onde o actor pode levar um pedido neste estado.
     *
     * @return list<OrderStatus>
     */
    public function nextFor(OrderStatus $from, OrderActor $actor): array
    {
        $next = [];

        foreach (self::TRANSITIONS[$from->value] ?? [] as $to => $actors) {
            if (in_array($actor, $actors, true)) {
                $next[] = OrderStatus::from($to);
            }
        }

        return $next;
    }
}
