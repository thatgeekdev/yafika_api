<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\OtpPurpose;
use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Auth\PhoneVerificationService;
use App\Services\Auth\TokenIssuer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * POST /api/v1/auth/register — creates a customer account from a verified
 * phone number and signs the device in.
 */
class RegisterController extends Controller
{
    public function __construct(
        private readonly PhoneVerificationService $verifications,
        private readonly TokenIssuer $tokens,
    ) {}

    public function __invoke(RegisterRequest $request): JsonResponse
    {
        /** @var array{name: string, phone: string, password: string, otp_code: string, device_name: string} $data */
        $data = $request->validated();

        // Checked outside any transaction so that a wrong guess is always
        // counted, even though the request then fails.
        $this->verifications->verify($data['phone'], OtpPurpose::Register, $data['otp_code']);

        try {
            $user = User::query()->create([
                'name' => $data['name'],
                'phone' => $data['phone'],
                'password' => $data['password'],
            ]);
        } catch (UniqueConstraintViolationException) {
            // Two registrations for the same number raced each other.
            throw ValidationException::withMessages([
                'phone' => 'Já existe uma conta com este número. Inicie sessão ou recupere a palavra-passe.',
            ]);
        }

        $user->forceFill(['phone_verified_at' => now(), 'last_login_at' => now()])->save();

        // O papel é sempre decidido aqui; nada do pedido o pode alterar.
        $user->assignRole(Role::findOrCreate(RoleName::Cliente->value));

        return ApiResponse::created([
            ...$this->tokens->issue($user, $data['device_name']),
            'user' => (new UserResource($user))->resolve($request),
        ]);
    }
}
