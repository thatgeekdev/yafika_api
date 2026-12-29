<?php

namespace App\Filament\Parceiro\Resources\MenuSections\Pages;

use App\Filament\Parceiro\Resources\MenuSections\MenuSectionResource;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ManageRecords;

class ManageMenuSections extends ManageRecords
{
    protected static string $resource = MenuSectionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Nova secção')
                ->mutateDataUsing(fn (array $data): array => $data + ['store_id' => Filament::getTenant()?->getKey()]),
        ];
    }
}
