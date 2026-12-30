<?php

namespace App\Filament\Parceiro\Resources\StoreHours;

use App\Filament\Parceiro\Resources\StoreHours\Pages\ManageStoreHours;
use App\Models\StoreHour;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TimePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StoreHourResource extends Resource
{
    public const DAYS = [
        1 => 'Segunda-feira', 2 => 'Terça-feira', 3 => 'Quarta-feira', 4 => 'Quinta-feira',
        5 => 'Sexta-feira', 6 => 'Sábado', 7 => 'Domingo',
    ];

    protected static ?string $model = StoreHour::class;

    protected static ?string $modelLabel = 'horário';

    protected static ?string $pluralModelLabel = 'horário de abertura';

    protected static ?string $navigationLabel = 'Horário';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('day_of_week')->label('Dia')->options(self::DAYS)->required(),
            // timezone(UTC): o horário é a hora local da loja e grava-se tal como escrito; sem isto o Filament
            // convertia de Maputo para UTC e a loja abria 2 horas mais cedo do que o dono escreveu.
            TimePicker::make('opens_at')->label('Abre às')->seconds(false)->timezone('UTC')->required(),
            TimePicker::make('closes_at')->label('Fecha às')->seconds(false)->timezone('UTC')->required()
                ->helperText('Se for igual ou anterior à abertura, a loja fecha no dia seguinte.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('day_of_week')->label('Dia')->formatStateUsing(fn ($state) => self::DAYS[(int) $state] ?? '')->sortable(),
                TextColumn::make('opens_at')->label('Abre')->formatStateUsing(fn ($state) => substr((string) $state, 0, 5)),
                TextColumn::make('closes_at')->label('Fecha')->formatStateUsing(fn ($state) => substr((string) $state, 0, 5)),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->defaultSort('day_of_week');
    }

    public static function getPages(): array
    {
        return ['index' => ManageStoreHours::route('/')];
    }
}
