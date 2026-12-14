<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Http\Responses\ApiResponse;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/stores/{id}/menu — secções, produtos e opções de uma loja.
 *
 * Produtos esgotados continuam no menu com is_available=false (a app mostra-os
 * sem botão de comprar). Produtos apagados nunca aparecem.
 */
class MenuController extends Controller
{
    public function show(Request $request, int $store): JsonResponse
    {
        $found = Store::query()->visible()->findOrFail($store);

        $products = Product::query()
            ->where('store_id', $found->id)
            ->with(['optionGroups.options'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('store_category_id');

        $sections = [];

        // Produtos sem secção primeiro, sem título.
        if ($products->has('')) {
            $sections[] = [
                'id' => null,
                'name' => null,
                'products' => ProductResource::collection($products->get(''))->resolve($request),
            ];
        }

        /** @var StoreCategory $section */
        foreach ($found->menuSections as $section) {
            $items = $products->get($section->id);

            if ($items === null) {
                continue; // secção vazia não aparece
            }

            $sections[] = [
                'id' => $section->id,
                'name' => $section->name,
                'products' => ProductResource::collection($items)->resolve($request),
            ];
        }

        return ApiResponse::success(['store_id' => $found->id, 'sections' => $sections]);
    }
}
