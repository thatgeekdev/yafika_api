<?php

namespace App\Filament\Resources\DeliveryPricingRules;

use App\Enums\PermissionName;
use App\Enums\PricingRuleStatus;
use App\Exceptions\ApiException;
use App\Filament\Resources\DeliveryPricingRules\Pages\CreateDeliveryPricingRule;
use App\Filament\Resources\DeliveryPricingRules\Pages\EditDeliveryPricingRule;
use App\Filament\Resources\DeliveryPricingRules\Pages\ListDeliveryPricingRules;
use App\Filament\Resources\ReadOnlyResource;
use App\Filament\Support\Painel;
use App\Models\DeliveryPricingRule;
use App\Services\Delivery\PricingRuleService;
use App\Services\Delivery\PricingService;
use App\Support\DecimalInput;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Tarifa de entrega: preço base + preço por quilómetro, com mínimo e máximo.
 * Uma versão publicada nunca se altera: para mudar preços cria-se um rascunho
 * novo, confere-se e publica-se. Os pedidos já feitos mantêm o preço que tinham.
 */
class DeliveryPricingRuleResource extends ReadOnlyResource
{
    /** Tecto de sanidade de cada valor em dinheiro: apanha um zero a mais (1 000 000,00 MT). */
    private const MAX_MONEY_MINOR = 100_000_000;

    protected static ?string $model = DeliveryPricingRule::class;

    protected static ?string $permission = PermissionName::PricingManage->value;

    protected static ?string $modelLabel = 'tarifa';

    protected static ?string $pluralModelLabel = 'tarifas de entrega';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static ?string $navigationLabel = 'Tarifas de entrega';

    protected static string|\UnitEnum|null $navigationGroup = 'Operação';

    protected static ?int $navigationSort = 31;

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    /** Só os rascunhos se editam; as versões publicadas são imutáveis. */
    public static function canEdit(Model $record): bool
    {
        return static::canViewAny()
            && $record instanceof DeliveryPricingRule
            && ! $record->isPublished();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Preço da entrega')
                ->description('Preço = taxa base + (distância em km × preço por km), nunca abaixo do mínimo nem acima do máximo.')
                ->columns(2)
                ->schema([
                    self::moneyField('base_fee', 'Taxa base', 'Cobrada em todas as entregas.'),
                    self::moneyField('per_km', 'Preço por quilómetro', 'Somado por cada km de distância.'),
                    self::moneyField('min_fee', 'Preço mínimo', 'A entrega nunca custa menos do que isto.'),
                    self::moneyField('max_fee', 'Preço máximo', 'A entrega nunca custa mais do que isto.')
                        ->rules([
                            fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                try {
                                    $max = DecimalInput::toScaled($value, 2);
                                    $min = DecimalInput::toScaled($get('min_fee'), 2);
                                } catch (InvalidArgumentException) {
                                    return; // já assinalado no próprio campo
                                }

                                if ($min > $max) {
                                    $fail('O máximo não pode ser menor do que o mínimo.');
                                }
                            },
                        ]),
                ]),
            Section::make('Ajustes')
                ->columns(2)
                ->schema([
                    TextInput::make('distance_factor')
                        ->label('Factor de estrada')
                        ->helperText('A distância medida é em linha recta. 1,30 soma 30 % para aproximar o caminho real. Entre 1 e 5.')
                        ->suffix('×')
                        ->required()
                        ->default('1,30')
                        ->rules([self::scaledRule(4, 10_000, 50_000, 'O factor tem de estar entre 1 e 5.')]),
                    TextInput::make('courier_share')
                        ->label('Parte do entregador')
                        ->helperText('Percentagem do preço da entrega que vai para o entregador. O resto fica com a Yafika.')
                        ->suffix('%')
                        ->required()
                        ->rules([self::scaledRule(2, 0, 10_000, 'A percentagem tem de estar entre 0 e 100.')]),
                    Textarea::make('notes')->label('Notas internas')->rows(2)->maxLength(500)->columnSpanFull(),
                ]),
        ]);
    }

    private static function moneyField(string $name, string $label, string $help): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->helperText($help)
            ->suffix('MT')
            ->required()
            ->rules([
                fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    try {
                        $minor = DecimalInput::toScaled($value, 2);
                    } catch (InvalidArgumentException $e) {
                        $fail($e->getMessage());

                        return;
                    }

                    if ($minor > self::MAX_MONEY_MINOR) {
                        $fail('Valor demasiado alto. Confirme se não escreveu zeros a mais.');
                    }
                },
            ]);
    }

    private static function scaledRule(int $scale, int $min, int $max, string $rangeMessage): Closure
    {
        return fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($scale, $min, $max, $rangeMessage): void {
            try {
                $scaled = DecimalInput::toScaled($value, $scale);
            } catch (InvalidArgumentException $e) {
                $fail($e->getMessage());

                return;
            }

            if ($scaled < $min || $scaled > $max) {
                $fail($rangeMessage);
            }
        };
    }

    /**
     * Do que a equipa escreveu para o que a base de dados guarda (centavos e pontos-base).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toValues(array $data): array
    {
        return [
            'base_fee_minor' => DecimalInput::toScaled($data['base_fee'] ?? null, 2),
            'per_km_minor' => DecimalInput::toScaled($data['per_km'] ?? null, 2),
            'min_fee_minor' => DecimalInput::toScaled($data['min_fee'] ?? null, 2),
            'max_fee_minor' => DecimalInput::toScaled($data['max_fee'] ?? null, 2),
            'distance_factor_bps' => DecimalInput::toScaled($data['distance_factor'] ?? null, 4),
            'courier_share_bps' => DecimalInput::toScaled($data['courier_share'] ?? null, 2),
            'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
        ];
    }

    /**
     * Da base de dados para os campos do formulário.
     *
     * @return array<string, mixed>
     */
    public static function toFormData(DeliveryPricingRule $rule): array
    {
        return [
            'base_fee' => DecimalInput::fromScaled($rule->base_fee_minor, 2),
            'per_km' => DecimalInput::fromScaled($rule->per_km_minor, 2),
            'min_fee' => DecimalInput::fromScaled($rule->min_fee_minor, 2),
            'max_fee' => DecimalInput::fromScaled($rule->max_fee_minor, 2),
            'distance_factor' => DecimalInput::fromScaled($rule->distance_factor_bps, 4),
            'courier_share' => DecimalInput::fromScaled($rule->courier_share_bps, 2),
            'notes' => $rule->notes,
        ];
    }

    /** Preço que o cliente pagaria a algumas distâncias em linha recta, para conferir antes de publicar. */
    public static function examples(DeliveryPricingRule $rule): string
    {
        $pricing = app(PricingService::class);
        $lines = [];

        foreach ([1000, 3000, 5000, 10000] as $metres) {
            $price = $pricing->forDistance($rule, $metres);
            $lines[] = sprintf('%d km: %s', intdiv($metres, 1000), Painel::mt($price->feeMinor));
        }

        return implode(' · ', $lines);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('version')->label('Versão')->sortable(),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => $state === PricingRuleStatus::Published ? 'Publicada' : 'Rascunho')
                    ->color(fn ($state) => $state === PricingRuleStatus::Published ? 'success' : 'warning'),
                TextColumn::make('base_fee_minor')->label('Taxa base')->formatStateUsing(fn ($state) => Painel::mt((int) $state)),
                TextColumn::make('per_km_minor')->label('Por km')->formatStateUsing(fn ($state) => Painel::mt((int) $state)),
                TextColumn::make('min_fee_minor')->label('Mínimo')->formatStateUsing(fn ($state) => Painel::mt((int) $state)),
                TextColumn::make('max_fee_minor')->label('Máximo')->formatStateUsing(fn ($state) => Painel::mt((int) $state)),
                TextColumn::make('distance_factor_bps')->label('Factor')
                    ->formatStateUsing(fn ($state) => '×'.DecimalInput::fromScaled((int) $state, 4)),
                TextColumn::make('courier_share_bps')->label('Entregador')
                    ->formatStateUsing(fn ($state) => DecimalInput::fromScaled((int) $state, 2).' %'),
                TextColumn::make('valid_from')->label('Em vigor desde')->dateTime('d/m/Y H:i')->placeholder('—'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('publish')
                    ->label('Publicar')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->visible(fn (DeliveryPricingRule $record): bool => ! $record->isPublished())
                    ->requiresConfirmation()
                    ->modalHeading('Publicar esta tarifa?')
                    ->modalDescription(fn (DeliveryPricingRule $record): string => 'Passa a valer já para todas as novas cotações e não se pode alterar depois. '
                        .'Preço da entrega por distância em linha recta — '.self::examples($record))
                    ->action(function (DeliveryPricingRule $record): void {
                        try {
                            app(PricingRuleService::class)->publish($record, auth()->user());
                        } catch (ApiException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title('Tarifa publicada.')->success()->send();
                    }),
                Action::make('newVersion')
                    ->label('Nova versão')
                    ->icon('heroicon-o-document-duplicate')
                    ->visible(fn (DeliveryPricingRule $record): bool => $record->isPublished())
                    ->modalDescription('Cria um rascunho com estes valores para os alterar. A tarifa em vigor só muda quando publicar.')
                    ->requiresConfirmation()
                    ->action(function (DeliveryPricingRule $record): void {
                        $draft = app(PricingRuleService::class)->createDraft(
                            $record->only(PricingRuleService::VALUE_FIELDS),
                            auth()->user(),
                        );

                        Notification::make()->title("Rascunho da versão {$draft->version} criado.")->success()->send();
                    }),
                Action::make('discard')
                    ->label('Apagar rascunho')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn (DeliveryPricingRule $record): bool => ! $record->isPublished())
                    ->requiresConfirmation()
                    ->action(function (DeliveryPricingRule $record): void {
                        try {
                            app(PricingRuleService::class)->deleteDraft($record, auth()->user());
                        } catch (ApiException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title('Rascunho apagado.')->success()->send();
                    }),
            ])
            ->emptyStateHeading('Ainda não há tarifas')
            ->emptyStateDescription('Crie a primeira tarifa e publique-a: sem tarifa publicada, nenhum pedido é aceite.')
            ->defaultSort('version', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDeliveryPricingRules::route('/'),
            'create' => CreateDeliveryPricingRule::route('/create'),
            'edit' => EditDeliveryPricingRule::route('/{record}/edit'),
        ];
    }
}
