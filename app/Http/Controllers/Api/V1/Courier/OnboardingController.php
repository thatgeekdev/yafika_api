<?php

namespace App\Http\Controllers\Api\V1\Courier;

use App\Enums\CourierStatus;
use App\Enums\VehicleType;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Courier\CourierOnboardingRequest;
use App\Http\Resources\CourierProfileResource;
use App\Http\Responses\ApiResponse;
use App\Models\CourierProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * GET / POST /api/v1/courier/onboarding — a candidatura a entregador.
 *
 * A conta fica pendente até a equipa aprovar. O papel "entregador" só é dado
 * na aprovação (comando da administração), nunca aqui.
 */
class OnboardingController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $profile = $this->user($request)->courierProfile;

        if ($profile === null) {
            throw new ApiException('not_found', 'Ainda não enviou a candidatura a entregador.', 404);
        }

        return ApiResponse::success((new CourierProfileResource($profile))->resolve($request));
    }

    public function store(CourierOnboardingRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $existing = $user->courierProfile;

        if ($existing !== null && $existing->status !== CourierStatus::Rejected) {
            throw new ApiException(
                'onboarding_already_submitted',
                $existing->isApproved()
                    ? 'Já é entregador aprovado.'
                    : 'A sua candidatura já foi enviada e está em análise.',
                409,
            );
        }

        $disk = Storage::disk((string) config('filesystems.documents_disk'));
        $directory = "courier-documents/{$user->id}";

        $documentPath = $disk->putFile($directory, $request->file('document_photo'));
        $facePath = $disk->putFile($directory, $request->file('face_photo'));

        if (! is_string($documentPath) || ! is_string($facePath)) {
            throw new ApiException('upload_failed', 'Não foi possível guardar os documentos. Tente novamente.', 500);
        }

        $vehicle = VehicleType::from($request->string('vehicle_type')->toString());

        $profile = $existing ?? new CourierProfile;
        $oldFiles = $existing === null ? [] : [$existing->document_path, $existing->face_path];

        $profile->forceFill([
            'user_id' => $user->id,
            'vehicle_type' => $vehicle,
            'plate' => $vehicle->needsPlate() ? $request->string('plate')->toString() : null,
            'document_path' => $documentPath,
            'face_path' => $facePath,
            'status' => CourierStatus::Pending,
            'rejection_reason' => null,
            'reviewed_by_id' => null,
            'reviewed_at' => null,
        ])->save();

        // Candidatura rejeitada e reenviada: os ficheiros antigos deixam de ser precisos.
        $disk->delete($oldFiles);

        return ApiResponse::created((new CourierProfileResource($profile))->resolve($request));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
