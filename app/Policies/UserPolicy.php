<?php

namespace App\Policies;

use App\Models\User;

/**
 * Who may see or change an account. For now only its owner; the Yafika team
 * gets access through permissions in commit 1.2 (spatie/laravel-permission).
 */
class UserPolicy
{
    public function view(User $actor, User $target): bool
    {
        return $actor->is($target);
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->is($target) && ! $actor->isSuspended();
    }

    public function delete(User $actor, User $target): bool
    {
        return false;
    }
}
