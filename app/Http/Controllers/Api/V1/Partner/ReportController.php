<?php

namespace App\Http\Controllers\Api\V1\Partner;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Reports\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/partner/reports — vendas e extracto das lojas de que a conta é membro (nunca de outras).
 */
class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function sales(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'store_id' => ['sometimes', 'integer', 'min:1'],
        ]);

        $this->assertSpan($data['from'], $data['to']);

        /** @var User $user */
        $user = $request->user();
        $result = $this->reports->partnerSales($user, $data['from'], $data['to'], isset($data['store_id']) ? (int) $data['store_id'] : null);

        return ApiResponse::success($result['days'], ['totals' => $result['totals'], 'currency' => 'MZN']);
    }

    public function statement(Request $request): JsonResponse
    {
        $data = $request->validate(['store_id' => ['sometimes', 'integer', 'min:1']]);

        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($this->reports->partnerStatement($user, isset($data['store_id']) ? (int) $data['store_id'] : null), ['currency' => 'MZN']);
    }

    private function assertSpan(string $from, string $to): void
    {
        if (\Carbon\CarbonImmutable::parse($from)->diffInDays(\Carbon\CarbonImmutable::parse($to)) > 92) {
            throw \Illuminate\Validation\ValidationException::withMessages(['to' => 'O período máximo é de 93 dias.']);
        }
    }
}
