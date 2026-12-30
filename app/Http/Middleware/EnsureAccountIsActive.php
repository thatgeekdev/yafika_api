<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses every authenticated request from a suspended account.
 *
 * User::suspend() already revokes the tokens; this is the second line of
 * defence for a status changed any other way (support tooling, SQL fix).
 * Pending accounts pass: couriers must be able to follow their approval.
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->isSuspended()) {
            throw new ApiException(
                'account_suspended',
                'A sua conta está suspensa. Contacte o apoio da Yafika.',
                403,
            );
        }

        return $next($request);
    }
}
