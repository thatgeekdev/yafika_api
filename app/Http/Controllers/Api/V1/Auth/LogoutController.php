<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LogoutController extends Controller
{
    /**
     * POST /api/v1/auth/logout — signs out this device only.
     */
    public function current(Request $request): JsonResponse
    {
        // Sair deste telemóvel: o push deixa de lhe chegar (a app envia o token do dispositivo).
        $deviceToken = $request->input('device_token');

        if (is_string($deviceToken) && $deviceToken !== '') {
            DeviceToken::query()->where('user_id', $this->user($request)->id)->where('token', $deviceToken)->delete();
        }

        // The API only accepts Bearer tokens, so this is always a stored token.
        $this->user($request)->currentAccessToken()->delete();

        return ApiResponse::noContent();
    }

    /**
     * POST /api/v1/auth/logout-all — signs out every device of the account,
     * e.g. after losing a phone.
     */
    public function all(Request $request): JsonResponse
    {
        DeviceToken::query()->where('user_id', $this->user($request)->id)->delete();
        $this->user($request)->tokens()->delete();

        return ApiResponse::noContent();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
