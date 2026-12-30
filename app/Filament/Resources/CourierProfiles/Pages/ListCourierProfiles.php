<?php

namespace App\Filament\Resources\CourierProfiles\Pages;

use App\Filament\Resources\CourierProfiles\CourierProfileResource;
use Filament\Resources\Pages\ListRecords;

class ListCourierProfiles extends ListRecords
{
    protected static string $resource = CourierProfileResource::class;
}
