<?php

namespace App\Policies;

use App\Models\Address;
use App\Models\User;

/**
 * Uma morada é só do seu dono. Nem a equipa da Yafika a lê por esta via: os
 * pedidos guardam uma cópia da morada para operações e suporte.
 */
class AddressPolicy
{
    public function view(User $user, Address $address): bool
    {
        return $user->id === $address->user_id;
    }

    public function update(User $user, Address $address): bool
    {
        return $this->view($user, $address);
    }

    public function delete(User $user, Address $address): bool
    {
        return $this->view($user, $address);
    }
}
