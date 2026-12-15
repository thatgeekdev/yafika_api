<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RefundRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\RefundService;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/admin/payments/{payment}/refunds — reembolso total ou parcial. Exige Idempotency-Key.
 */
class RefundController extends Controller
{
    public function store(RefundRequest $request, int $payment, RefundService $refunds): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $key = $request->idempotencyKey();

        $found = Payment::query()->findOrFail($payment);

        $amount = $request->validated('amount_minor');

        $result = $refunds->refund($admin, $found, $amount === null ? null : (int) $amount, (string) $request->validated('reason'), $key);
        $refund = $result['refund'];

        $data = [
            'id' => $refund->id,
            'payment_id' => $refund->payment_id,
            'order_id' => $refund->order_id,
            'amount_minor' => $refund->amount_minor,
            'currency' => $refund->currency,
            'status' => $refund->status,
            'reason' => $refund->reason,
            'created_at' => $refund->created_at->toIso8601String(),
        ];

        return $result['replayed']
            ? ApiResponse::success($data, headers: ['Idempotent-Replayed' => 'true'])
            : ApiResponse::created($data);
    }
}
