<?php

namespace App\Filament\Resources\Stores;

use App\Enums\PermissionName;
use App\Filament\Resources\ReadOnlyResource;
use App\Filament\Resources\Stores\Pages\CreateStore;
use App\Filament\Resources\Stores\Pages\EditStore;
use App\Filament\Resources\Stores\Pages\ListStores;
use App\Filament\Resources\Stores\RelationManagers\MembersRelationManager;
use App\Models\Category;
use App\Models\Store;
use App\Rules\MozambiqueCoordinates;
use App\Support\DecimalInput;
use App\Support\PhoneNumber;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * As lojas da plataforma. A administração cria-as, define onde ficam e quem
 * as gere; o parceiro trata do dia-a-dia (horário, pausa, catálogo) em /parceiro.
 */
class StoreResource extends ReadOnlyResource
{
    protected static ?string $model = Store::class;

    protected static ?string $permission = PermissionName::UsersManageRoles->value;

    protected static ?string $modelLabel = 'loja';

    protected static ?string $pluralModelLabel = 'lojas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?string $navigationLabel = 'Lojas';

    protected static string|\UnitEnum|null $navigationGroup = 'Pessoas';

    protected static ?int $navigationSort = 21;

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
            Section::make('Loja')->columns(2)->schema([
                Select::make('partner_id')->label('Parceiro')
                    ->relationship('partner', 'name')->searchable()->preload()->required(),
                Select::make('city_id')->label('Cidade')
                    ->relationship('city', 'name')->preload()->required(),
                TextInput::make('name')->label('Nome da loja')->required()->maxLength(150),
                TextInput::make('phone')->label('Telefone da loja')->tel()->maxLength(20)
                    ->helperText('Opcional. Por exemplo 84 123 4567.')
                    ->rules([
                        fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            if (filled($value) && PhoneNumber::normalize((string) $value) === null) {
                                $fail('Indique um telefone de Moçambique válido.');
                            }
                        },
                    ]),
                TextInput::make('mpesa_number')->label('Número M-Pesa para receber')->tel()->maxLength(20)
                    ->helperText('Os clientes pagam os produtos a este número. Sem ele, a loja não aceita o pagamento directo.')
                    ->rules([
                        fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            if (filled($value) && PhoneNumber::normalize((string) $value) === null) {
                                $fail('Indique um número de Moçambique válido.');
                            }
                        },
                    ]),
                TextInput::make('mpesa_holder')->label('Nome na conta M-Pesa')->maxLength(120)
                    ->helperText('O cliente vê este nome ao pagar, para confirmar que é a loja certa.'),
                Select::make('categories')->label('Categorias')
                    ->options(fn (): array => Category::query()->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all())
                    ->multiple()->preload()
                    ->helperText('Aparecem na app como filtros (Restaurantes, Mercearia…).')
                    ->columnSpanFull(),
                Textarea::make('description')->label('Descrição')->maxLength(500)->rows(2)->columnSpanFull(),
            ]),
            Section::make('Localização')
                ->description('A distância da entrega mede-se a partir daqui. No Google Maps, clique com o botão direito na loja e copie os dois números.')
                ->columns(2)
                ->schema([
                    TextInput::make('address_line')->label('Morada')->required()->maxLength(255)->columnSpanFull(),
                    TextInput::make('latitude')->label('Latitude')->helperText('Na Beira é negativa, por exemplo -19,8436.')
                        ->required(fn (Get $get): bool => (bool) $get('is_published'))
                        ->rules([self::coordinateRule()]),
                    TextInput::make('longitude')->label('Longitude')->helperText('Por exemplo 34,8389.')
                        ->required(fn (Get $get): bool => (bool) $get('is_published'))
                        ->rules([self::coordinateRule()]),
                    TextInput::make('max_radius_km')->label('Raio máximo de entrega (km)')
                        ->helperText('Opcional. Deixe vazio para limitar só pela zona de entrega.')
                        ->suffix('km')
                        ->rules([
                            fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                if (blank($value)) {
                                    return;
                                }

                                try {
                                    $metres = DecimalInput::toScaled((string) $value, 3);
                                } catch (InvalidArgumentException $e) {
                                    $fail($e->getMessage());

                                    return;
                                }

                                if ($metres < 500 || $metres > 100_000) {
                                    $fail('O raio tem de estar entre 0,5 e 100 km.');
                                }
                            },
                        ]),
                ]),
            Section::make('Estado')->columns(2)->schema([
                Toggle::make('is_published')->label('Publicada')
                    ->helperText('Só as lojas publicadas, de parceiros activos, aparecem aos clientes. Precisa de localização.'),
                Toggle::make('is_paused')->label('Pausada')
                    ->helperText('Pára novos pedidos (o parceiro também o pode fazer).'),
            ]),
        ]);
    }

    /** Cada coordenada tem de ser um número e o par tem de estar em Moçambique. */
    private static function coordinateRule(): Closure
    {
        return fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
            $latitude = self::number($get('latitude'));
            $longitude = self::number($get('longitude'));
            $filled = collect([$get('latitude'), $get('longitude')])->filter(fn ($v) => filled($v))->count();

            if ($filled === 0) {
                return;
            }

            if ($filled === 1) {
                $fail('Preencha a latitude e a longitude, ou nenhuma das duas.');

                return;
            }

            if ($latitude === null || $longitude === null) {
                $fail('Escreva as coordenadas como número, por exemplo -19,8436.');

                return;
            }

            if (! MozambiqueCoordinates::contains($latitude, $longitude)) {
                $fail('As coordenadas estão fora de Moçambique. Confirme que não trocou a latitude (cerca de -19,8) com a longitude (cerca de 34,8).');
            }
        };
    }

    private static function number(mixed $value): ?float
    {
        $text = str_replace(',', '.', trim((string) $value));

        return is_numeric($text) ? (float) $text : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toValues(array $data): array
    {
        $latitude = self::number($data['latitude'] ?? null);
        $longitude = self::number($data['longitude'] ?? null);

        return [
            'partner_id' => $data['partner_id'],
            'city_id' => $data['city_id'],
            'name' => trim((string) $data['name']),
            'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
            'address_line' => trim((string) $data['address_line']),
            'latitude' => $latitude === null ? null : number_format($latitude, 6, '.', ''),
            'longitude' => $longitude === null ? null : number_format($longitude, 6, '.', ''),
            'max_delivery_radius_m' => filled($data['max_radius_km'] ?? null) ? DecimalInput::toScaled((string) $data['max_radius_km'], 3) : null,
            'phone' => filled($data['phone'] ?? null) ? PhoneNumber::normalize((string) $data['phone']) : null,
            'mpesa_number' => filled($data['mpesa_number'] ?? null) ? PhoneNumber::normalize((string) $data['mpesa_number']) : null,
            'mpesa_holder' => filled($data['mpesa_holder'] ?? null) ? trim((string) $data['mpesa_holder']) : null,
            'is_published' => (bool) ($data['is_published'] ?? false),
            'is_paused' => (bool) ($data['is_paused'] ?? false),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Loja')->searchable()->sortable(),
                TextColumn::make('partner.name')->label('Parceiro')->searchable()->sortable(),
                TextColumn::make('city.name')->label('Cidade'),
                IconColumn::make('is_published')->label('Publicada')->boolean(),
                IconColumn::make('is_paused')->label('Pausada')->boolean(),
                TextColumn::make('members_count')->label('Membros')->counts('members'),
            ])
            ->filters([TernaryFilter::make('is_published')->label('Publicada')])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('Ainda não há lojas')
            ->emptyStateDescription('Crie um parceiro e depois a sua primeira loja.')
            ->defaultSort('name');
    }

    public static function getRelations(): array
    {
        return [MembersRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStores::route('/'),
            'create' => CreateStore::route('/create'),
            'edit' => EditStore::route('/{record}/edit'),
        ];
    }
}
