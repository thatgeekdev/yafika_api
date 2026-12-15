<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\QuoteRequest;
use App\Http\Resources\QuoteResource;
use App\Http\Responses\ApiResponse;
use App\Models\DeliveryQuote;
use App\Models\Store;
use App\Models\User;
use App\Services\Delivery\QuoteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/v1/quotes e GET /api/v1/quotes/{id}.
 *
 * Só se aceitam identificadores e quantidades; todos os preços vêm do servidor.
 */
class QuoteController extends Controller
{
    public function store(QuoteRequest $request, QuoteService $quotes): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $store = Store::query()->visible()->findOrFail($request->integer('store_id'));
        $address = $user->addresses()->findOrFail($request->integer('address_id'));

        /** @var list<array{product_id: int, quantity: int, option_ids?: list<int>}> $lines */
        $lines = $request->validated('items');

        $quote = $quotes->create($user, $store, $address, $lines);

        return ApiResponse::created((new QuoteResource($quote))->resolve($request));
    }

    public function show(Request $request, string $quote): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $found = DeliveryQuote::query()->where('user_id', $user->id)->findOrFail($quote);

        return ApiResponse::success((new QuoteResource($found))->resolve($request));
    }
}
