<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Rating;
use App\Models\User;
use App\Services\Ratings\RatingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Moderação de comentários (permissão ratings.moderate). A nota conta sempre; só o comentário se esconde.
 */
class RatingController extends Controller
{
    public function __construct(private readonly RatingService $ratings) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'store_id' => ['sometimes', 'integer', 'min:1'],
            'with_comment' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $paginator = Rating::query()
            ->when(isset($data['store_id']), fn ($q) => $q->where('store_id', $data['store_id']))
            ->when($request->boolean('with_comment'), fn ($q) => $q->whereNotNull('comment'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 20), page: (int) ($data['page'] ?? 1));

        return ApiResponse::success(
            $paginator->getCollection()->map(fn (Rating $r): array => $this->present($r))->all(),
            ['page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total()],
        );
    }

    public function hide(Request $request, int $rating): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']]);

        /** @var User $staff */
        $staff = $request->user();

        $hidden = $this->ratings->hideComment($staff, Rating::query()->findOrFail($rating), $data['reason']);

        return ApiResponse::success($this->present($hidden));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Rating $r): array
    {
        return [
            'id' => $r->id,
            'order_id' => $r->order_id,
            'store_id' => $r->store_id,
            'courier_id' => $r->courier_id,
            'store_rating' => $r->store_rating,
            'courier_rating' => $r->courier_rating,
            'comment' => $r->comment,
            'comment_hidden' => $r->comment_hidden,
            'created_at' => $r->created_at->toIso8601String(),
        ];
    }
}
