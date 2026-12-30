<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Me\AddressRequest;
use App\Http\Resources\AddressResource;
use App\Http\Responses\ApiResponse;
use App\Models\Address;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /api/v1/me/addresses — as moradas do cliente autenticado.
 *
 * A pesquisa parte sempre das moradas do próprio: o identificador de outra
 * pessoa responde 404, como se não existisse.
 */
class AddressController extends Controller
{
    public const MAX_PER_USER = 10;

    public function index(Request $request): JsonResponse
    {
        $addresses = $this->user($request)->addresses()
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        return ApiResponse::success(AddressResource::collection($addresses)->resolve($request));
    }

    public function store(AddressRequest $request): JsonResponse
    {
        $user = $this->user($request);

        $address = DB::transaction(function () use ($user, $request): Address {
            // Bloqueia o cliente para que dois pedidos em simultâneo não passem do limite.
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            if ($user->addresses()->count() >= self::MAX_PER_USER) {
                throw new ApiException(
                    'address_limit_reached',
                    'Já tem '.self::MAX_PER_USER.' moradas. Apague uma antes de acrescentar outra.',
                    409,
                );
            }

            $address = new Address;
            $address->fill($request->safe()->except('is_default'));
            $address->user_id = $user->id;
            // A primeira morada é sempre a predefinida.
            $makeDefault = $request->boolean('is_default') || ! $user->addresses()->exists();
            $address->is_default = false;
            $address->save();

            if ($makeDefault) {
                $this->makeDefault($user, $address);
            }

            return $address;
        });

        return ApiResponse::created((new AddressResource($address->refresh()))->resolve($request));
    }

    public function show(Request $request, int $address): JsonResponse
    {
        $found = $this->find($request, $address);

        return ApiResponse::success((new AddressResource($found))->resolve($request));
    }

    public function update(AddressRequest $request, int $address): JsonResponse
    {
        $user = $this->user($request);
        $found = $this->find($request, $address);

        DB::transaction(function () use ($user, $found, $request): void {
            $found->fill($request->safe()->except('is_default'))->save();

            if ($request->has('is_default')) {
                $request->boolean('is_default')
                    ? $this->makeDefault($user, $found)
                    : $this->unsetDefault($user, $found);
            }
        });

        return ApiResponse::success((new AddressResource($found->refresh()))->resolve($request));
    }

    public function destroy(Request $request, int $address): JsonResponse
    {
        $user = $this->user($request);
        $found = $this->find($request, $address);

        DB::transaction(function () use ($user, $found): void {
            $wasDefault = $found->is_default;
            $found->delete();

            // Se apagou a predefinida, a mais recente das restantes passa a sê-lo.
            if ($wasDefault) {
                $next = $user->addresses()->latest('id')->first();
                if ($next !== null) {
                    $this->makeDefault($user, $next);
                }
            }
        });

        return ApiResponse::noContent();
    }

    private function find(Request $request, int $id): Address
    {
        return $this->user($request)->addresses()->findOrFail($id);
    }

    private function makeDefault(User $user, Address $address): void
    {
        $user->addresses()->where('is_default', true)->where('id', '!=', $address->id)->update(['is_default' => false]);
        $address->forceFill(['is_default' => true])->save();
    }

    /**
     * Retirar a predefinição não deixa o cliente sem nenhuma: se era a única
     * predefinida, continua a ser (ver testes).
     */
    private function unsetDefault(User $user, Address $address): void
    {
        // Sem predefinida o app não tem por onde começar; mantém a regra simples.
        if ($address->is_default && $user->addresses()->count() === 1) {
            return;
        }

        if ($address->is_default) {
            $address->forceFill(['is_default' => false])->save();
            $other = $user->addresses()->where('id', '!=', $address->id)->latest('id')->first();
            $other?->forceFill(['is_default' => true])->save();
        }
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
