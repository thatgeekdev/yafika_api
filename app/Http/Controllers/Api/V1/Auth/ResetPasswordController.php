<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\OtpPurpose;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Auth\PhoneVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * POST /api/v1/auth/password/reset — sets a new password with the code from
 * POST /auth/otp (purpose "reset_password").
 *
 * Every existing session is revoked: if someone else knew the old password,
 * they are signed out. The user then signs in again with the new password.
 */
class ResetPasswordController extends Controller
{
    public function __construct(private readonly PhoneVerificationService $verifications) {}

    public function __invoke(ResetPasswordRequest $request): JsonResponse
    {
        /** @var array{phone: string, otp_code: string, password: string} $data */
        $data = $request->validated();

        // Codes are only sent to existing, non-suspended accounts, so for any
        // other number this fails with the same "invalid code" answer.
        $this->verifications->verify($data['phone'], OtpPurpose::ResetPassword, $data['otp_code']);

        $user = User::query()->where('phone', $data['phone'])->first();

        if ($user === null || $user->isSuspended()) {
            throw new ApiException('otp_invalid', 'O código é inválido ou expirou. Verifique ou peça um novo código.', 422);
        }

        DB::transaction(function () use ($user, $data) {
            $user->forceFill(['password' => $data['password']])->save();
            $user->tokens()->delete();
        });

        return ApiResponse::success([
            'message' => 'Palavra-passe alterada. Inicie sessão com a nova palavra-passe.',
        ]);
    }
}
