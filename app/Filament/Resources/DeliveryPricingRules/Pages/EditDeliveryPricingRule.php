<?php

namespace App\Filament\Resources\DeliveryPricingRules\Pages;

use App\Filament\Resources\DeliveryPricingRules\DeliveryPricingRuleResource;
use App\Models\DeliveryPricingRule;
use App\Services\Delivery\PricingRuleService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditDeliveryPricingRule extends EditRecord
{
    protected static string $resource = DeliveryPricingRuleResource::class;

    protected static ?string $title = 'Editar rascunho da tarifa';

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var DeliveryPricingRule $rule */
        $rule = $this->getRecord();

        return DeliveryPricingRuleResource::toFormData($rule);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var DeliveryPricingRule $record */
        return app(PricingRuleService::class)->updateDraft(
            $record,
            DeliveryPricingRuleResource::toValues($data),
            auth()->user(),
        );
    }
}
