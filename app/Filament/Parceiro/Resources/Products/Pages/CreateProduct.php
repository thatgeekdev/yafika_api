<?php

namespace App\Filament\Parceiro\Resources\Products\Pages;

use App\Filament\Parceiro\Resources\Products\ProductResource;
use App\Models\Product;
use App\Models\Store;
use App\Services\Admin\AuditLogger;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    /** Depois de criar, abre o produto para juntar opções (tamanho, extras). */
    protected function getRedirectUrl(): string
    {
        return ProductResource::getUrl('edit', ['record' => $this->getRecord()]);
    }

    protected function handleRecordCreation(array $data): Model
    {
        $store = Filament::getTenant();

        if (! $store instanceof Store) {
            throw new InvalidArgumentException('Loja em falta.');
        }

        return DB::transaction(function () use ($data, $store): Model {
            $product = Product::query()->create($data + ['store_id' => $store->id, 'currency' => 'MZN']);

            app(AuditLogger::class)->record('product.created', $product, [], $product->only(['store_id', 'name', 'price_minor', 'is_available']), auth()->user());

            return $product;
        });
    }
}
