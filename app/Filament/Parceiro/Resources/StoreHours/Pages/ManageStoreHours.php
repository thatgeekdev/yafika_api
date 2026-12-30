<?php

namespace App\Filament\Parceiro\Resources\StoreHours\Pages;

use App\Filament\Parceiro\Resources\StoreHours\StoreHourResource;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ManageRecords;

class ManageStoreHours extends ManageRecords
{
    protected static string $resource = StoreHourResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Novo horário')
                ->mutateDataUsing(fn (array $data): array => $data + ['store_id' => Filament::getTenant()?->getKey()]),
        ];
    }
}
