<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\DeliveryFailureReason;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use App\Services\Admin\OrderInterventionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Intervenções do operador (permissão orders.intervene).
 */
class InterventionController extends Controller
{
    public function __construct(private readonly OrderInterventionService $interventions) {}

    public function cancel(Request $request, int $order): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:300'],
            'refund' => ['sometimes', 'boolean'],
        ]);

        $result = $this->interventions->cancel(
            $this->operator($request),
            Order::query()->findOrFail($order),
            $data['reason'],
            (bool) ($data['refund'] ?? false),
        );

        return ApiResponse::success([
            'id' => $result['order']->id,
            'status' => $result['order']->status->value,
            'payment_status' => $result['order']->payment_status->value,
            'refunded' => $result['refunded'],
            // Pago e ainda por reembolsar: a administração faz o reembolso.
            'refund_pending' => $result['refund_pending'],
        ]);
    }

    public function reassign(Request $request, int $delivery): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:300'],
            'courier_id' => ['sometimes', 'integer', 'exists:users,id'],
        ]);

        $newCourier = isset($data['courier_id']) ? User::query()->findOrFail((int) $data['courier_id']) : null;

        $result = $this->interventions->reassign(
            $this->operator($request),
            Delivery::query()->findOrFail($delivery),
            $data['reason'],
            $newCourier,
        );

        return ApiResponse::success(['id' => $result->id, 'status' => $result->status->value]);
    }

    public function markFailed(Request $request, int $delivery): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(DeliveryFailureReason::values())],
            'note' => [Rule::requiredIf(fn (): bool => $request->input('reason') === DeliveryFailureReason::Other->value), 'nullable', 'string', 'min:3', 'max:500'],
        ]);

        $result = $this->interventions->markFailed(
            $this->operator($request),
            Delivery::query()->findOrFail($delivery),
            DeliveryFailureReason::from($data['reason']),
            $data['note'] ?? null,
        );

        return ApiResponse::success(['id' => $result->id, 'status' => $result->status->value]);
    }

    private function operator(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
