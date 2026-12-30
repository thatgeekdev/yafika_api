<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\CourierProfile;
use App\Models\User;

/**
 * A candidatura é vista pelo próprio e pela equipa que a aprova. Aprovar ou
 * rejeitar exige a permissão couriers.approve e nunca é sobre a própria.
 */
class CourierProfilePolicy
{
    public function view(User $actor, CourierProfile $profile): bool
    {
        return $actor->id === $profile->user_id || $actor->can(PermissionName::CouriersApprove->value);
    }

    public function review(User $actor, CourierProfile $profile): bool
    {
        return $actor->id !== $profile->user_id
            && $actor->can(PermissionName::CouriersApprove->value);
    }
}
