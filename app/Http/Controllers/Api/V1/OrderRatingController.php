<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Order;
use App\Models\Rating;
use App\Models\User;
use App\Services\Ratings\RatingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /orders/{order}/rating — o cliente avalia o pedido que recebeu.
 */
class OrderRatingController extends Controller
{
    public function __construct(private readonly RatingService $ratings) {}

    public function show(Request $request, int $order): JsonResponse
    {
        $found = $this->ownOrder($request, $order);

        $rating = Rating::query()->where('order_id', $found->id)->first();

        return ApiResponse::success($rating === null ? null : $this->present($rating));
    }

    public function store(Request $request, int $order): JsonResponse
    {
        $found = $this->ownOrder($request, $order);

        $data = $request->validate([
            'store_rating' => ['required', 'integer', 'between:1,5'],
            'courier_rating' => ['sometimes', 'nullable', 'integer', 'between:1,5'],
            'comment' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $rating = $this->ratings->rate($user, $found, (int) $data['store_rating'], isset($data['courier_rating']) ? (int) $data['courier_rating'] : null, $data['comment'] ?? null);

        return ApiResponse::created($this->present($rating));
    }

    private function ownOrder(Request $request, int $order): Order
    {
        /** @var User $user */
        $user = $request->user();

        return Order::query()->where('user_id', $user->id)->findOrFail($order);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Rating $r): array
    {
        return [
            'order_id' => $r->order_id,
            'store_rating' => $r->store_rating,
            'courier_rating' => $r->courier_rating,
            'comment' => $r->comment,
            'created_at' => $r->created_at->toIso8601String(),
        ];
    }
}
