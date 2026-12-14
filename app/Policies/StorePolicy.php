<?php

namespace App\Policies;

use App\Enums\PartnerStatus;
use App\Enums\StoreMemberRole;
use App\Models\Store;
use App\Models\User;

/**
 * Quem pode ver e gerir uma loja. O acesso nasce da associação à loja
 * (store_members), nunca de um identificador conhecido: ser dono da loja A
 * não dá nada sobre a loja B.
 *
 * - view:    qualquer membro (vê também lojas ainda não publicadas)
 * - pause:   dono ou funcionário (parar e retomar pedidos)
 * - update:  só o dono (dados, horário)
 * - manageMembers: só o dono
 *
 * Um parceiro suspenso perde todas as escritas, mas os membros continuam a
 * ver os seus dados.
 */
class StorePolicy
{
    public function view(User $user, Store $store): bool
    {
        return $user->roleInStore($store) !== null;
    }

    public function pause(User $user, Store $store): bool
    {
        return $user->roleInStore($store) !== null && $this->partnerIsNotSuspended($store);
    }

    public function update(User $user, Store $store): bool
    {
        return $user->roleInStore($store) === StoreMemberRole::Owner && $this->partnerIsNotSuspended($store);
    }

    public function manageMembers(User $user, Store $store): bool
    {
        return $this->update($user, $store);
    }

    private function partnerIsNotSuspended(Store $store): bool
    {
        return $store->partner->status !== PartnerStatus::Suspended;
    }
}
