<?php

namespace App\Http\Controllers\Api\V1\Courier;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Base dos endpoints do entregador: só entregadores aprovados e activos.
 */
abstract class CourierController extends Controller
{
    protected function courier(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->canReceiveDeliveries()) {
            throw new ApiException(
                'courier_not_approved',
                'Esta função é só para entregadores aprovados.',
                403,
            );
        }

        return $user;
    }
}
