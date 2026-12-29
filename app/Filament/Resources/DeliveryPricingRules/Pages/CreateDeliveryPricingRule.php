<?php

namespace App\Filament\Resources\DeliveryPricingRules\Pages;

use App\Filament\Resources\DeliveryPricingRules\DeliveryPricingRuleResource;
use App\Services\Delivery\PricingRuleService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateDeliveryPricingRule extends CreateRecord
{
    protected static string $resource = DeliveryPricingRuleResource::class;

    protected static ?string $title = 'Nova tarifa';

    /** A tarifa nasce sempre como rascunho; só passa a valer quando for publicada. */
    protected function handleRecordCreation(array $data): Model
    {
        return app(PricingRuleService::class)->createDraft(
            DeliveryPricingRuleResource::toValues($data),
            auth()->user(),
        );
    }
}
