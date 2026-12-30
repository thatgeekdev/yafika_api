<?php

namespace App\Filament\Resources\ServiceZones\Pages;

use App\Filament\Resources\ServiceZones\ServiceZoneResource;
use App\Services\Admin\AuditLogger;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditServiceZone extends EditRecord
{
    protected static string $resource = ServiceZoneResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data): Model {
            $keys = ['city_id', 'name', 'is_active', 'polygon'];
            $before = $record->only($keys);

            $record->update($data);

            app(AuditLogger::class)->record('service_zone.updated', $record, $before, $record->only($keys), auth()->user());

            return $record;
        });
    }
}
