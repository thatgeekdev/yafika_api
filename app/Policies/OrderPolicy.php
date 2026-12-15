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

    /**
     * A loja pode agir sobre o pedido: a conta é membro da loja e o parceiro está activo.
     * Um parceiro suspenso continua a ver os pedidos mas não age sobre eles.
     */
    public function partnerAct(User $user, Order $order): bool
    {
        $order->loadMissing('store.partner');

        return $order->store->partner->isActive()
            && $user->storeMemberships()->where('store_id', $order->store_id)->exists();
    }
}
