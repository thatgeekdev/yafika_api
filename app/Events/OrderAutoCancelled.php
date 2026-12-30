<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Um pedido foi cancelado pelo sistema (a loja não respondeu ou o pagamento expirou).
 * As notificações ao cliente (push, Fase 8) ouvem este evento.
 */
class OrderAutoCancelled
{
    use Dispatchable;

    public function __construct(public readonly Order $order, public readonly string $reason) {}
}
