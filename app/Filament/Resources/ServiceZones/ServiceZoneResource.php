<?php

namespace App\Filament\Resources\ServiceZones;

use App\Enums\PermissionName;
use App\Filament\Resources\ReadOnlyResource;
use App\Filament\Resources\ServiceZones\Pages\CreateServiceZone;
use App\Filament\Resources\ServiceZones\Pages\EditServiceZone;
use App\Filament\Resources\ServiceZones\Pages\ListServiceZones;
use App\Models\ServiceZone;
use App\Support\Geo\GeoJsonPolygon;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Onde a Yafika entrega. Quem tem a permissão de tarifas cria e edita zonas;
 * nunca se apagam (desactivam-se), para não perder o histórico.
 */
class ServiceZoneResource extends ReadOnlyResource
{
    protected static ?string $model = ServiceZone::class;

    protected static ?string $permission = PermissionName::PricingManage->value;

    protected static ?string $modelLabel = 'zona de entrega';

    protected static ?string $pluralModelLabel = 'zonas de entrega';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static ?string $navigationLabel = 'Zonas de entrega';

    protected static string|\UnitEnum|null $navigationGroup = 'Operação';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('city_id')
                ->label('Cidade')
                ->relationship('city', 'name')
                ->required()
                ->preload(),
            TextInput::make('name')->label('Nome da zona')->required()->maxLength(100),
            Toggle::make('is_active')
                ->label('Zona activa')
                ->helperText('Desligada, os clientes desta zona deixam de poder fazer pedidos.')
                ->default(true),
            Textarea::make('polygon')
                ->label('Contorno da zona (GeoJSON)')
                ->helperText(
                    'Desenhe a zona em geojson.io, escolha Save → GeoJSON e cole aqui o conteúdo. '
                    .'Cada ponto é [longitude, latitude] (a Beira fica perto de 34,8 e -19,8).'
                )
                ->rows(14)
                ->required()
                ->columnSpanFull()
                ->extraInputAttributes(['style' => 'font-family: monospace; font-size: 0.8rem'])
                ->formatStateUsing(fn ($state) => is_array($state)
                    ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
                    : $state)
                ->rules([
                    fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        try {
                            GeoJsonPolygon::normalise((string) $value);
                        } catch (InvalidArgumentException $e) {
                            $fail($e->getMessage());
                        }
                    },
                ])
                ->dehydrateStateUsing(fn ($state) => GeoJsonPolygon::normalise((string) $state)),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Zona')->searchable()->sortable(),
                TextColumn::make('city.name')->label('Cidade')->sortable(),
                IconColumn::make('is_active')->label('Activa')->boolean(),
                TextColumn::make('polygon')->label('Pontos do contorno')
                    ->state(fn (ServiceZone $record): int => max(0, count($record->polygon['coordinates'][0] ?? []) - 1)),
                TextColumn::make('updated_at')->label('Actualizada')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('Ainda não há zonas de entrega')
            ->emptyStateDescription('Sem uma zona activa, nenhum pedido é aceite.')
            ->defaultSort('id');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListServiceZones::route('/'),
            'create' => CreateServiceZone::route('/create'),
            'edit' => EditServiceZone::route('/{record}/edit'),
        ];
    }
}
