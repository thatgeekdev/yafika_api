<?php

namespace App\Filament\Parceiro\Resources\Products\Pages;

use App\Filament\Parceiro\Resources\Products\ProductResource;
use App\Services\Admin\AuditLogger;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data): Model {
            $keys = ['name', 'price_minor', 'is_available', 'store_category_id'];
            $before = $record->only($keys);

            $record->update($data);

            app(AuditLogger::class)->record('product.updated', $record, $before, $record->only($keys), auth()->user());

            return $record;
        });
    }
}
