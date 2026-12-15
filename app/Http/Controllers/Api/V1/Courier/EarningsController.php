<?php

namespace App\Http\Controllers\Api\V1\Courier;

use App\Http\Responses\ApiResponse;
use App\Services\Delivery\CashControlService;
use App\Services\Delivery\CourierEarningsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /courier/earnings?days=14 — ganhos por dia e na semana (hora de Maputo).
 */
class EarningsController extends CourierController
{
    public function show(Request $request, CourierEarningsService $earnings): JsonResponse
    {
        $courier = $this->courier($request);
        $days = (int) ($request->validate(['days' => ['sometimes', 'integer', 'between:1,60']])['days'] ?? 14);

        return ApiResponse::success($earnings->summary($courier, $days));
    }

    public function cash(Request $request, CashControlService $cash): JsonResponse
    {
        $courier = $this->courier($request);

        return ApiResponse::success([
            'held_minor' => $cash->held($courier),
            'limit_minor' => config('delivery.cash_limit_minor'),
            'currency' => 'MZN',
        ]);
    }
}
