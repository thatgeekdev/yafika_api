<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET / PATCH /api/v1/me — the signed-in account.
 */
class MeController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success((new UserResource($this->user($request)))->resolve($request));
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $this->user($request);

        $user->fill($request->validated());

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return ApiResponse::success((new UserResource($user))->resolve($request));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
