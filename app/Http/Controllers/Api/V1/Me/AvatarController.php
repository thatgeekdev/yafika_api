<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\MediaFile;
use App\Models\User;
use App\Services\Media\ImageStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /me/avatar — a foto de perfil da conta (cliente ou entregador).
 * Guardada na base de dados, em quadrado de até 512 px.
 */
class AvatarController extends Controller
{
    public const SIZE = 512;

    public function store(Request $request, ImageStore $images): JsonResponse
    {
        $request->validate([
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'photo.required' => 'Escolhe uma foto.',
            'photo.mimes' => 'Envia uma foto em JPEG, PNG ou WebP.',
            'photo.max' => 'A foto é demasiado grande. O máximo é 5 MB.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $old = $user->avatar_path;

        $media = $images->storeUpload($request->file('photo'), $user, self::SIZE, square: true);
        $user->forceFill(['avatar_path' => $media->reference()])->save();
        MediaFile::forget($old);

        return ApiResponse::success((new UserResource($user))->resolve($request));
    }

    public function destroy(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $old = $user->avatar_path;

        $user->forceFill(['avatar_path' => null])->save();
        MediaFile::forget($old);

        return ApiResponse::success((new UserResource($user))->resolve($request));
    }
}
