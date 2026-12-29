<?php

namespace App\Filament\Parceiro\Resources\Products\RelationManagers;

use App\Filament\Parceiro\Resources\Products\ProductResource;
use App\Models\Product;
use App\Support\DecimalInput;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Opções do produto: tamanho, extras, ponto da carne… Cada grupo diz quantas
 * escolhas o cliente tem de fazer e cada opção pode somar um acréscimo ao preço.
 */
class OptionGroupsRelationManager extends RelationManager
{
    protected static string $relationship = 'optionGroups';

    protected static ?string $title = 'Opções (tamanho, extras…)';

    public static function canViewForRecord(Model $ownerRecord, string $pageName): bool
    {
        return $ownerRecord instanceof Product && Gate::allows('update', $ownerRecord);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nome do grupo')->required()->maxLength(100)
                ->helperText('Por exemplo "Tamanho" ou "Extras".'),
            TextInput::make('min_select')->label('Mínimo a escolher')->numeric()->integer()->minValue(0)->maxValue(20)->default(0)->required()
                ->helperText('0 = o cliente pode não escolher nada; 1 = tem de escolher.'),
            TextInput::make('max_select')->label('Máximo a escolher')->numeric()->integer()->minValue(1)->maxValue(20)->default(1)->required()
                ->rules([
                    fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        if ((int) $get('min_select') > (int) $value) {
                            $fail('O máximo não pode ser menor do que o mínimo.');
                        }
                    },
                ]),
            TextInput::make('sort_order')->label('Ordem')->numeric()->integer()->minValue(0)->maxValue(9999)->default(0),
            Repeater::make('options')->label('Opções')
                ->relationship()
                ->orderColumn('sort_order')
                ->minItems(1)
                ->maxItems(30)
                ->addActionLabel('Adicionar opção')
                ->columnSpanFull()
                ->rules([
                    fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        if (is_array($value) && (int) $get('min_select') > count($value)) {
                            $fail('O mínimo a escolher é maior do que o número de opções.');
                        }
                    },
                ])
                ->schema([
                    TextInput::make('name')->label('Opção')->required()->maxLength(100),
                    TextInput::make('price_delta_minor')->label('Acréscimo ao preço')->suffix('MT')->required()->default('0')
                        ->helperText('0 se não custar mais.')
                        ->rules([ProductResource::moneyRule(true)])
                        ->formatStateUsing(fn ($state) => is_int($state) ? DecimalInput::fromScaled($state, 2) : $state)
                        ->dehydrateStateUsing(fn ($state) => DecimalInput::toScaled($state, 2)),
                    Toggle::make('is_available')->label('Disponível')->default(true),
                ])
                ->columns(3),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Grupo'),
                TextColumn::make('min_select')->label('Mín.'),
                TextColumn::make('max_select')->label('Máx.'),
                TextColumn::make('options_count')->label('Opções')->counts('options'),
            ])
            ->headerActions([CreateAction::make()->label('Novo grupo de opções')])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('Sem opções')
            ->emptyStateDescription('Use opções se o cliente puder escolher, por exemplo, o tamanho ou extras.')
            ->defaultSort('sort_order');
    }
}
