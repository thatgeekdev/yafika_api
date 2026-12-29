<?php

namespace App\Filament\Resources\DeliveryPricingRules\Pages;

use App\Filament\Resources\DeliveryPricingRules\DeliveryPricingRuleResource;
use App\Filament\Support\Painel;
use App\Services\Delivery\PricingRuleService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListDeliveryPricingRules extends ListRecords
{
    protected static string $resource = DeliveryPricingRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nova tarifa')];
    }

    public function getSubheading(): string|Htmlable|null
    {
        $active = app(PricingRuleService::class)->activeAt();

        if ($active === null) {
            return 'Atenção: não há nenhuma tarifa publicada. Neste momento ninguém consegue fazer pedidos.';
        }

        return sprintf(
            'Em vigor: versão %d — base %s + %s por km (mínimo %s, máximo %s).',
            $active->version,
            Painel::mt($active->base_fee_minor),
            Painel::mt($active->per_km_minor),
            Painel::mt($active->min_fee_minor),
            Painel::mt($active->max_fee_minor),
        );
    }
}
