<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\StoreResource;
use App\Http\Responses\ApiResponse;
use App\Models\Store;
use App\Services\Stores\StoreAvailability;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;

/**
 * GET /api/v1/stores e /api/v1/stores/{id} — lojas que o cliente pode ver.
 *
 * Só lojas publicadas, de parceiro activo e de cidade activa. Qualquer outra
 * (rascunho, suspensa) responde 404, como se não existisse.
 */
class StoreController extends Controller
{
    private const DEFAULT_PER_PAGE = 20;

    private const MAX_PER_PAGE = 50;

    public function index(Request $request, StoreAvailability $availability): JsonResponse
    {
        $filters = Validator::make($request->query(), [
            'category' => ['sometimes', 'string', 'max:80'],
            'q' => ['sometimes', 'string', 'max:100'],
            'open_now' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ])->validate();

        $perPage = (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE);
        $page = (int) ($filters['page'] ?? 1);

        $query = Store::query()
            ->visible()
            ->withAvg('ratings as rating_avg', 'store_rating')
            ->withCount('ratings as rating_count')
            ->with(['city', 'categories', 'hours', 'hourExceptions' => $this->recentExceptions()])
            ->when($filters['category'] ?? null, fn (Builder $q, string $slug) => $q->whereHas(
                'categories',
                fn (Builder $category) => $category->where('slug', $slug)->where('is_active', true),
            ))
            ->when($filters['q'] ?? null, fn (Builder $q, string $term) => $q->where(
                'name',
                'ilike',
                '%'.addcslashes($term, '\\%_').'%',
            ))
            ->orderBy('name')
            ->orderBy('id');

        if ($request->boolean('open_now')) {
            // O horário é calculado em PHP (fuso, feriados, janelas depois da
            // meia-noite); com dezenas de lojas na Beira isto é suficiente.
            $open = $query->get()->filter(fn (Store $store) => $availability->isOpenAt($store))->values();

            $paginator = new LengthAwarePaginator(
                $open->forPage($page, $perPage)->values(),
                $open->count(),
                $perPage,
                $page,
            );
        } else {
            $paginator = $query->paginate($perPage, page: $page);
        }

        return ApiResponse::success(
            StoreResource::collection($paginator->getCollection())->resolve($request),
            [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        );
    }

    public function show(Request $request, int $store): JsonResponse
    {
        $found = Store::query()
            ->visible()
            ->withAvg('ratings as rating_avg', 'store_rating')
            ->withCount('ratings as rating_count')
            ->with(['city', 'categories', 'hours', 'hourExceptions' => $this->recentExceptions()])
            ->findOrFail($store);

        return ApiResponse::success((new StoreResource($found))->resolve($request));
    }

    /**
     * Só interessam os dias excepcionais de ontem em diante.
     */
    private function recentExceptions(): \Closure
    {
        return fn ($query) => $query->where('date', '>=', now()->subDays(2)->toDateString());
    }
}
