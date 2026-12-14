<?php

namespace App\Services\Orders;

use App\Models\Order;

/**
 * Resultado de criar um pedido: o pedido e se veio de uma repetição do mesmo pedido.
 */
final readonly class PlacedOrder
{
    public function __construct(public Order $order, public bool $replayed) {}
}
