<?php

namespace App\Filament\Resources\Stores\Pages;

use App\Filament\Resources\Stores\StoreResource;
use App\Models\Store;
use App\Services\Admin\AuditLogger;
use App\Support\DecimalInput;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class EditStore extends EditRecord
{
    protected static string $resource = StoreResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Store $store */
        $store = $this->getRecord();

        return [
            'partner_id' => $store->partner_id,
            'city_id' => $store->city_id,
            'name' => $store->name,
            'phone' => $store->phone,
            'mpesa_number' => $store->mpesa_number,
            'mpesa_holder' => $store->mpesa_holder,
            'categories' => $store->categories()->pluck('categories.id')->all(),
            'description' => $store->description,
            'address_line' => $store->address_line,
            'latitude' => $store->latitude,
            'longitude' => $store->longitude,
            'max_radius_km' => $store->max_delivery_radius_m === null ? null : rtrim(rtrim(DecimalInput::fromScaled($store->max_delivery_radius_m, 3), '0'), ','),
            'is_published' => $store->is_published,
            'is_paused' => $store->is_paused,
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof Store) {
            throw new InvalidArgumentException('Registo inesperado.');
        }

        return DB::transaction(function () use ($record, $data): Model {
            $values = StoreResource::toValues($data);
            $before = $record->only(array_keys($values));

            $record->update($values);
            $record->categories()->sync($data['categories'] ?? []);

            app(AuditLogger::class)->record('store.updated', $record, $before, $record->only(array_keys($values)), auth()->user());

            return $record;
        });
    }
}
