<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

/**
 * Um pedido é do cliente que o fez. A loja e a administração têm os seus
 * próprios acessos (painéis), nunca por esta via.
 */
class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return $user->id === $order->user_id;
    }

    public function cancel(User $user, Order $order): bool
    {
        return $user->id === $order->user_id;
    }
}
