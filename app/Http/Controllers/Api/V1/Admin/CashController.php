<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\CashRemittance;
use App\Models\User;
use App\Services\Delivery\CashControlService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Numerário dos entregadores (permissão cash.manage).
 */
class CashController extends Controller
{
    public function __construct(private readonly CashControlService $cash) {}

    public function show(int $courier): JsonResponse
    {
        $user = User::query()->findOrFail($courier);

        return ApiResponse::success($this->summary($user));
    }

    public function store(Request $request, int $courier): JsonResponse
    {
        /** @var User $operator */
        $operator = $request->user();
        $user = User::query()->findOrFail($courier);

        $data = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $row = $this->cash->remit($operator, $user, (int) $data['amount_minor'], $data['note'] ?? null);

        return ApiResponse::created($this->resource($row) + ['held_minor' => $this->cash->held($user)]);
    }

    public function reverse(Request $request, int $remittance): JsonResponse
    {
        /** @var User $operator */
        $operator = $request->user();
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);

        $row = $this->cash->reverse($operator, CashRemittance::query()->findOrFail($remittance), $data['reason']);

        return ApiResponse::created($this->resource($row));
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(User $courier): array
    {
        return [
            'courier_id' => $courier->id,
            'collected_minor' => $this->cash->collected($courier),
            'remitted_minor' => $this->cash->remitted($courier),
            'held_minor' => $this->cash->held($courier),
            'limit_minor' => config('delivery.cash_limit_minor'),
            'currency' => 'MZN',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resource(CashRemittance $row): array
    {
        return [
            'id' => $row->id,
            'courier_id' => $row->courier_id,
            'amount_minor' => $row->amount_minor,
            'currency' => $row->currency,
            'reversal_of_id' => $row->reversal_of_id,
            'created_at' => $row->created_at->toIso8601String(),
        ];
    }
}
