<?php

namespace App\Filament\Parceiro\Resources\MenuSections;

use App\Filament\Parceiro\Resources\MenuSections\Pages\ManageMenuSections;
use App\Models\StoreCategory;
use App\Models\StoreMember;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * As secções do menu da loja (Pratos, Bebidas, Sobremesas…): é por elas que o
 * cliente navega. Cada loja tem as suas.
 */
class MenuSectionResource extends Resource
{
    protected static ?string $model = StoreCategory::class;

    protected static ?string $modelLabel = 'secção';

    protected static ?string $pluralModelLabel = 'secções do menu';

    protected static ?string $navigationLabel = 'Secções do menu';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?int $navigationSort = 10;

    /** Nunca se listam secções de lojas de que a conta não é membro, além do filtro da loja activa. */
    public static function getEloquentQuery(): Builder
    {
        $userId = (int) auth()->id();

        return parent::getEloquentQuery()->whereIn(
            'store_id',
            StoreMember::query()->where('user_id', $userId)->select('store_id'),
        );
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nome da secção')->required()->maxLength(100),
            TextInput::make('sort_order')->label('Ordem')->numeric()->integer()->minValue(0)->maxValue(9999)->default(0)
                ->helperText('As secções aparecem da menor para a maior ordem.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Secção')->searchable(),
                TextColumn::make('products_count')->label('Produtos')->counts('products'),
                TextColumn::make('sort_order')->label('Ordem')->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->modalDescription('Os produtos desta secção não se apagam: ficam sem secção.'),
            ])
            ->emptyStateHeading('Ainda não há secções')
            ->emptyStateDescription('Crie secções como "Pratos" ou "Bebidas" para organizar o menu.')
            ->defaultSort('sort_order');
    }

    public static function getPages(): array
    {
        return ['index' => ManageMenuSections::route('/')];
    }
}
