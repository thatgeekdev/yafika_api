<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\OtpPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RequestOtpRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Auth\PhoneVerificationService;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/auth/otp — sends a one-time code by SMS.
 *
 * For password resets the answer is identical whether or not the number has an
 * account, so the endpoint cannot be used to discover who uses Yafika.
 */
class OtpController extends Controller
{
    public function __construct(private readonly PhoneVerificationService $verifications) {}

    public function __invoke(RequestOtpRequest $request): JsonResponse
    {
        $phone = $request->phone();
        $purpose = $request->purpose();

        if ($this->shouldSend($phone, $purpose)) {
            $this->verifications->send($phone, $purpose, $request->ip());
        }

        return ApiResponse::success([
            'phone' => PhoneNumber::mask($phone),
            'expires_in' => $this->verifications->ttlMinutes() * 60,
            'resend_in' => $this->verifications->resendCooldownSeconds(),
        ], status: 202);
    }

    private function shouldSend(string $phone, OtpPurpose $purpose): bool
    {
        if ($purpose === OtpPurpose::Register) {
            return true;
        }

        $user = User::query()->where('phone', $phone)->first();

        return $user !== null && ! $user->isSuspended();
    }
}
