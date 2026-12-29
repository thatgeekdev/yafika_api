<?php

namespace App\Filament\Resources\ServiceZones\Pages;

use App\Filament\Resources\ServiceZones\ServiceZoneResource;
use App\Models\ServiceZone;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListServiceZones extends ListRecords
{
    protected static string $resource = ServiceZoneResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nova zona')];
    }

    public function getSubheading(): string|Htmlable|null
    {
        if (ServiceZone::query()->active()->exists()) {
            return null;
        }

        return 'Atenção: não há nenhuma zona activa. Neste momento ninguém consegue fazer pedidos.';
    }
}
