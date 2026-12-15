<?php

namespace App\Services\Auth;

use App\Models\User;

/**
 * Issues one Sanctum token per device. The device name (e.g. "Samsung A14")
 * lets the user and the support team recognise and revoke a session.
 */
class TokenIssuer
{
    /**
     * @return array{token: string, token_type: string, expires_at: string|null}
     */
    public function issue(User $user, string $deviceName): array
    {
        $expiresAt = now()->addMinutes((int) config('sanctum.expiration'));

        $token = $user->createToken($deviceName, ['*'], $expiresAt);

        return [
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }
}
