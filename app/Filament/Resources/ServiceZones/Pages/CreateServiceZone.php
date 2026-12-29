<?php

namespace App\Filament\Resources\ServiceZones\Pages;

use App\Filament\Resources\ServiceZones\ServiceZoneResource;
use App\Models\ServiceZone;
use App\Services\Admin\AuditLogger;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateServiceZone extends CreateRecord
{
    protected static string $resource = ServiceZoneResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data): Model {
            $zone = ServiceZone::query()->create($data);

            app(AuditLogger::class)->record(
                'service_zone.created',
                $zone,
                [],
                $zone->only(['city_id', 'name', 'is_active', 'polygon']),
                auth()->user(),
            );

            return $zone;
        });
    }
}
