<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Auth\TokenIssuer;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * POST /api/v1/auth/login — phone + password, one token per device.
 *
 * After 5 failed attempts for the same number from the same IP, further
 * attempts are refused for a minute (429). The answer for "unknown number" and
 * "wrong password" is the same, so the endpoint does not reveal who has an
 * account; a suspended account is only reported after the right password.
 */
class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    private static ?string $dummyHash = null;

    public function __construct(private readonly TokenIssuer $tokens) {}

    public function __invoke(LoginRequest $request): JsonResponse
    {
        /** @var array{phone: string, password: string, device_name: string} $data */
        $data = $request->validated();

        $throttleKey = 'login|'.$data['phone'].'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $wait = RateLimiter::availableIn($throttleKey);

            throw new ApiException(
                'too_many_login_attempts',
                "Demasiadas tentativas. Tente novamente dentro de {$wait} segundos.",
                429,
                ['retry_after' => $wait],
            );
        }

        $user = User::query()->where('phone', $data['phone'])->first();

        if (! $this->passwordMatches($user, $data['password'])) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

            throw new ApiException('invalid_credentials', 'Número ou palavra-passe incorrectos.', 401);
        }

        /** @var User $user */
        if ($user->isSuspended()) {
            throw new ApiException(
                'account_suspended',
                'A sua conta está suspensa. Contacte o apoio da Yafika.',
                403,
            );
        }

        RateLimiter::clear($throttleKey);
        $user->forceFill(['last_login_at' => now()])->save();

        return ApiResponse::success([
            ...$this->tokens->issue($user, $data['device_name']),
            'user' => (new UserResource($user))->resolve($request),
        ]);
    }

    /**
     * Always runs one hash check, so an unknown number takes as long to answer
     * as a known one.
     */
    private function passwordMatches(?User $user, string $password): bool
    {
        if ($user === null) {
            self::$dummyHash ??= Hash::make('yafika-timing-equaliser');
            Hash::check($password, self::$dummyHash);

            return false;
        }

        return Hash::check($password, $user->password);
    }
}
