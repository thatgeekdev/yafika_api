<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Order;
use App\Models\Receipt;
use App\Models\User;
use App\Services\DirectPayments\DirectPaymentService;
use App\Services\DirectPayments\ReceiptService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Pagamento directo, do lado do cliente: enviar a referência do M-Pesa e ver os comprovativos.
 */
class DirectPaymentController extends Controller
{
    public function reference(Request $request, int $order, DirectPaymentService $payments): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate(['reference' => ['required', 'string', 'max:40']]);

        $part = $payments->submitReference($user, $this->ownOrder($request, $order), $data['reference']);

        return ApiResponse::success(['status' => $part->status->value, 'reference' => $part->reference]);
    }

    public function receipts(Request $request, int $order, ReceiptService $receipts): JsonResponse
    {
        $found = $this->ownOrder($request, $order);

        $data = Receipt::query()->where('order_id', $found->id)->orderBy('id')->get()->map(fn (Receipt $r) => [
            'number' => $r->number,
            'kind' => $r->kind,
            'label' => $r->kindLabel(),
            'order_number' => $r->order_number,
            'payer_name' => $r->payer_name,
            'payee_name' => $r->payee_name,
            'amount_minor' => $r->amount_minor,
            'currency' => $r->currency,
            'method' => $r->method,
            'reference' => $r->reference,
            'issued_at' => $r->issued_at->toIso8601String(),
            'print_url' => $receipts->printUrl($r, 30),
        ])->all();

        return ApiResponse::success($data);
    }

    private function ownOrder(Request $request, int $id): Order
    {
        /** @var User $user */
        $user = $request->user();

        $order = Order::query()->findOrFail($id);

        if (Gate::forUser($user)->denies('view', $order)) {
            throw (new ModelNotFoundException)->setModel(Order::class, [$id]);
        }

        return $order;
    }
}
