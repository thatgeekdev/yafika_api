<?php

namespace App\Http\Controllers\Api\V1\Courier;

use App\Http\Requests\Courier\CourierLocationRequest;
use App\Http\Responses\ApiResponse;
use App\Models\CourierPresence;
use App\Models\User;
use App\Services\Delivery\CourierPresenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET/POST /courier/status e POST /courier/location.
 */
class PresenceController extends CourierController
{
    public function __construct(private readonly CourierPresenceService $presence) {}

    public function show(Request $request): JsonResponse
    {
        $courier = $this->courier($request);

        return ApiResponse::success($this->resource($this->presence->presence($courier), $courier));
    }

    public function update(Request $request): JsonResponse
    {
        $courier = $this->courier($request);

        $online = $request->validate(['online' => ['required', 'boolean']])['online'];

        $presence = $online ? $this->presence->goOnline($courier) : $this->presence->goOffline($courier);

        return ApiResponse::success($this->resource($presence, $courier));
    }

    public function location(CourierLocationRequest $request): JsonResponse
    {
        $courier = $this->courier($request);

        $presence = $this->presence->updateLocation(
            $courier,
            (float) $request->validated('latitude'),
            (float) $request->validated('longitude'),
        );

        return ApiResponse::success($this->resource($presence, $courier));
    }

    /**
     * @return array<string, mixed>
     */
    private function resource(CourierPresence $presence, User $courier): array
    {
        return [
            'online' => $presence->is_online,
            'online_since' => $presence->online_since?->toIso8601String(),
            'located_at' => $presence->located_at?->toIso8601String(),
            'has_active_delivery' => $this->presence->activeDelivery($courier) !== null,
        ];
    }
}
