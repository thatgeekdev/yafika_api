<?php

namespace App\Filament\Pages;

use App\Enums\PermissionName;
use App\Filament\Support\Painel;
use App\Models\Store;
use App\Rules\MozambiqueCoordinates;
use App\Services\Delivery\PricingRuleService;
use App\Services\Delivery\PricingService;
use App\Services\Delivery\ServiceAreaChecker;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Simulador para a equipa: escolhe-se uma loja e um ponto e vê-se se a Yafika
 * entrega lá e quanto custa, com a zona e a tarifa em vigor. Não grava nada.
 */
class DeliveryCalculator extends Page
{
    protected string $view = 'filament.pages.delivery-calculator';

    protected static ?string $title = 'Testar entrega';

    protected static ?string $navigationLabel = 'Testar entrega';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|\UnitEnum|null $navigationGroup = 'Operação';

    protected static ?int $navigationSort = 32;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array{ok: bool, lines: list<string>}|null */
    public ?array $result = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can(PermissionName::PricingManage->value) === true;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('store_id')
                    ->label('Loja')
                    ->options(fn (): array => Store::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->required(),
                TextInput::make('latitude')
                    ->label('Latitude da morada')
                    ->helperText('Por exemplo -19,8436 (Beira) ou -25,9692 (Maputo): em Moçambique é sempre negativa.')
                    ->required(),
                TextInput::make('longitude')
                    ->label('Longitude da morada')
                    ->helperText('Por exemplo 34,8389 (Beira) ou 32,5732 (Maputo).')
                    ->required(),
            ])
            ->statePath('data');
    }

    public function calculate(): void
    {
        $data = $this->getSchema('form')?->getState() ?? [];

        $store = Store::query()->find($data['store_id'] ?? null);
        $latitude = $this->number($data['latitude'] ?? null);
        $longitude = $this->number($data['longitude'] ?? null);

        if ($store === null) {
            $this->result = ['ok' => false, 'lines' => ['Escolha uma loja.']];

            return;
        }

        if ($latitude === null || $longitude === null || ! MozambiqueCoordinates::contains($latitude, $longitude)) {
            $this->result = ['ok' => false, 'lines' => [
                'Coordenadas inválidas ou fora de Moçambique. Beira: latitude -19,8 e longitude 34,8. Maputo: latitude -25,9 e longitude 32,6.',
            ]];

            return;
        }

        $check = app(ServiceAreaChecker::class)->check($store, $latitude, $longitude);

        if ($check !== ServiceAreaChecker::OK) {
            $this->result = ['ok' => false, 'lines' => [match ($check) {
                ServiceAreaChecker::OUTSIDE_ZONE => 'Não entregamos aqui: o ponto está fora de todas as zonas activas.',
                ServiceAreaChecker::OUTSIDE_RADIUS => 'Não entregamos aqui: o ponto está para lá do raio máximo desta loja.',
                default => 'A loja tem raio máximo mas não tem localização. Configure a localização da loja.',
            }]];

            return;
        }

        $rule = app(PricingRuleService::class)->activeAt();

        if ($rule === null) {
            $this->result = ['ok' => false, 'lines' => ['A morada está dentro da zona, mas não há nenhuma tarifa publicada.']];

            return;
        }

        if ($store->latitude === null || $store->longitude === null) {
            $this->result = ['ok' => false, 'lines' => ['A loja não tem localização, por isso não se calcula a distância.']];

            return;
        }

        $price = app(PricingService::class)->quote(
            $rule,
            (float) $store->latitude,
            (float) $store->longitude,
            $latitude,
            $longitude,
        );

        $this->result = ['ok' => true, 'lines' => [
            'Entregamos nesta morada.',
            sprintf('Distância em linha recta: %s km', number_format($price->straightLineMetres / 1000, 2, ',', ' ')),
            sprintf('Distância considerada (com factor de estrada): %s km', number_format($price->effectiveMetres / 1000, 2, ',', ' ')),
            'Preço da entrega: '.Painel::mt($price->feeMinor),
            'Ganho do entregador: '.Painel::mt($price->courierEarningMinor),
            "Tarifa usada: versão {$rule->version}",
        ]];
    }

    private function number(mixed $value): ?float
    {
        $text = str_replace(',', '.', trim((string) $value));

        return is_numeric($text) ? (float) $text : null;
    }
}
