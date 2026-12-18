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
            TimePicker::make('opens_at')->label('Abre às')->seconds(false)->required(),
            TimePicker::make('closes_at')->label('Fecha às')->seconds(false)->required()
                ->helperText('Se for igual ou anterior à abertura, a loja fecha no dia seguinte.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('day_of_week')->label('Dia')->formatStateUsing(fn ($state) => self::DAYS[(int) $state] ?? '')->sortable(),
                TextColumn::make('opens_at')->label('Abre')->formatStateUsing(fn ($s) => substr((string) $s, 0, 5)),
                TextColumn::make('closes_at')->label('Fecha')->formatStateUsing(fn ($s) => substr((string) $s, 0, 5)),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->defaultSort('day_of_week');
    }

    public static function getPages(): array
    {
        return ['index' => ManageStoreHours::route('/')];
    }
}
