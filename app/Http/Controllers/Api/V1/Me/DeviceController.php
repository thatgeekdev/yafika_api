<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * /me/devices — o token de push de cada telemóvel em que a conta está aberta.
 */
class DeviceController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:512'],
            'platform' => ['required', Rule::in(['android', 'ios'])],
        ]);

        /** @var User $user */
        $user = $request->user();

        // O mesmo telemóvel pode mudar de conta: o token passa para quem está agora.
        DeviceToken::query()->updateOrCreate(
            ['token' => $data['token']],
            ['user_id' => $user->id, 'platform' => $data['platform'], 'last_used_at' => now()],
        );

        return ApiResponse::noContent();
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:512']]);

        /** @var User $user */
        $user = $request->user();

        DeviceToken::query()->where('user_id', $user->id)->where('token', $data['token'])->delete();

        return ApiResponse::noContent();
    }
}
