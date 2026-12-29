<?php

namespace App\Filament\Parceiro\Resources\Products;

use App\Filament\Parceiro\Resources\Products\Pages\CreateProduct;
use App\Filament\Parceiro\Resources\Products\Pages\EditProduct;
use App\Filament\Parceiro\Resources\Products\Pages\ListProducts;
use App\Filament\Parceiro\Resources\Products\RelationManagers\OptionGroupsRelationManager;
use App\Filament\Support\Painel;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCategory;
use App\Models\StoreMember;
use App\Services\Admin\AuditLogger;
use App\Support\DecimalInput;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * Os produtos da loja. Quem decide o que cada pessoa pode fazer é a
 * ProductPolicy (dono e funcionário editam; só o dono apaga). O preço é
 * escrito em MT e guardado em centavos inteiros.
 */
class ProductResource extends Resource
{
    /** Tecto de sanidade para apanhar zeros a mais: 1 000 000,00 MT. */
    private const MAX_MINOR = 100_000_000;

    protected static ?string $model = Product::class;

    protected static ?string $modelLabel = 'produto';

    protected static ?string $pluralModelLabel = 'produtos';

    protected static ?string $navigationLabel = 'Produtos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?int $navigationSort = 11;

    protected static ?string $recordTitleAttribute = 'name';

    /**
     * Além do filtro da loja activa que o painel aplica, nunca se listam produtos
     * de lojas de que a conta não é membro. A policy consulta a loja e o parceiro
     * de cada linha, por isso carregam-se de uma vez.
     */
    public static function getEloquentQuery(): Builder
    {
        $userId = (int) auth()->id();

        return parent::getEloquentQuery()
            ->whereIn('store_id', StoreMember::query()->where('user_id', $userId)->select('store_id'))
            ->with(['store.partner', 'storeCategory']);
    }

    public static function canViewAny(): bool
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Store && auth()->user()?->roleInStore($tenant) !== null;
    }

    public static function canCreate(): bool
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Store && Gate::allows('create', [Product::class, $tenant]);
    }

    public static function canView(Model $record): bool
    {
        return Gate::allows('view', $record);
    }

    public static function canEdit(Model $record): bool
    {
        return Gate::allows('update', $record);
    }

    public static function canDelete(Model $record): bool
    {
        return Gate::allows('delete', $record);
    }

    /** Valor em MT escrito pela pessoa → centavos; recusa texto, negativos e zeros a mais. */
    public static function moneyRule(bool $allowZero): Closure
    {
        return fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($allowZero): void {
            try {
                $minor = DecimalInput::toScaled($value, 2);
            } catch (InvalidArgumentException $e) {
                $fail($e->getMessage());

                return;
            }

            if (! $allowZero && $minor === 0) {
                $fail('O preço tem de ser maior do que zero.');
            }

            if ($minor > self::MAX_MINOR) {
                $fail('Valor demasiado alto. Confirme se não escreveu zeros a mais.');
            }
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nome do produto')->required()->maxLength(150),
            TextInput::make('price_minor')->label('Preço')->suffix('MT')->required()
                ->helperText('Em meticais, por exemplo 350 ou 350,50.')
                ->rules([self::moneyRule(false)])
                ->formatStateUsing(fn ($state) => is_int($state) ? DecimalInput::fromScaled($state, 2) : $state)
                ->dehydrateStateUsing(fn ($state) => DecimalInput::toScaled($state, 2)),
            Select::make('store_category_id')->label('Secção do menu')
                ->options(function (): array {
                    $tenant = Filament::getTenant();

                    return $tenant instanceof Store
                        ? StoreCategory::query()->where('store_id', $tenant->id)->orderBy('sort_order')->orderBy('id')->pluck('name', 'id')->all()
                        : [];
                })
                ->placeholder('Sem secção')
                ->helperText('Crie as secções primeiro, em "Secções do menu".'),
            TextInput::make('sort_order')->label('Ordem')->numeric()->integer()->minValue(0)->maxValue(9999)->default(0),
            Textarea::make('description')->label('Descrição')->maxLength(500)->rows(3)->columnSpanFull(),
            Toggle::make('is_available')->label('Disponível')
                ->helperText('Desligue quando acabar: o produto deixa de poder ser pedido.')
                ->default(true),
            FileUpload::make('image_path')->label('Foto')
                ->image()
                ->disk((string) config('filesystems.media_disk'))
                ->directory('products')
                ->visibility('public')
                ->maxSize(2048)
                ->imageResizeMode('contain')
                ->imageResizeTargetWidth('1024')
                ->imageResizeTargetHeight('1024')
                ->visible(fn (): bool => (bool) config('filesystems.media_uploads')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Produto')->searchable()->sortable(),
                TextColumn::make('storeCategory.name')->label('Secção')->placeholder('—'),
                TextColumn::make('price_minor')->label('Preço')->formatStateUsing(fn ($state) => Painel::mt((int) $state))->sortable(),
                IconColumn::make('is_available')->label('Disponível')->boolean(),
                TextColumn::make('sort_order')->label('Ordem')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('store_category_id')->label('Secção')->relationship('storeCategory', 'name'),
                TernaryFilter::make('is_available')->label('Disponível'),
            ])
            ->recordActions([
                Action::make('toggle')
                    ->label(fn (Product $record): string => $record->is_available ? 'Marcar esgotado' : 'Voltar a disponível')
                    ->icon(fn (Product $record): string => $record->is_available ? 'heroicon-o-no-symbol' : 'heroicon-o-check-circle')
                    ->color(fn (Product $record): string => $record->is_available ? 'warning' : 'success')
                    ->visible(fn (Product $record): bool => Gate::allows('toggleAvailability', $record))
                    ->action(function (Product $record): void {
                        $record->update(['is_available' => ! $record->is_available]);

                        app(AuditLogger::class)->record(
                            'product.availability_changed',
                            $record,
                            ['is_available' => ! $record->is_available],
                            ['is_available' => $record->is_available],
                            auth()->user(),
                        );

                        Notification::make()->title($record->is_available ? 'Produto disponível.' : 'Produto marcado como esgotado.')->success()->send();
                    }),
                EditAction::make(),
                DeleteAction::make()->modalDescription('O produto deixa de aparecer. Os pedidos já feitos não mudam.'),
            ])
            ->emptyStateHeading('Ainda não há produtos')
            ->emptyStateDescription('Crie o primeiro produto para os clientes poderem pedir.')
            ->defaultSort('sort_order');
    }

    public static function getRelations(): array
    {
        return [OptionGroupsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
