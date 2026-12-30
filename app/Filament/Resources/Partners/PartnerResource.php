<?php

namespace App\Filament\Resources\Partners;

use App\Enums\PartnerStatus;
use App\Enums\PermissionName;
use App\Filament\Resources\Partners\Pages\CreatePartner;
use App\Filament\Resources\Partners\Pages\EditPartner;
use App\Filament\Resources\Partners\Pages\ListPartners;
use App\Filament\Resources\ReadOnlyResource;
use App\Models\Partner;
use App\Support\DecimalInput;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * As empresas parceiras. Só a administração as cria; uma loja de um parceiro
 * que não esteja "activo" não aparece aos clientes.
 */
class PartnerResource extends ReadOnlyResource
{
    protected static ?string $model = Partner::class;

    protected static ?string $permission = PermissionName::UsersManageRoles->value;

    protected static ?string $modelLabel = 'parceiro';

    protected static ?string $pluralModelLabel = 'parceiros';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?string $navigationLabel = 'Parceiros';

    protected static string|\UnitEnum|null $navigationGroup = 'Pessoas';

    protected static ?int $navigationSort = 20;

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
            TextInput::make('name')->label('Nome da empresa')->required()->maxLength(150),
            TextInput::make('nuit')->label('NUIT')->maxLength(9)->minLength(9)
                ->regex('/^[0-9]{9}$/')
                ->validationMessages(['regex' => 'O NUIT tem 9 algarismos.'])
                ->unique(ignoreRecord: true),
            Select::make('status')->label('Estado')
                ->options(collect(PartnerStatus::cases())->mapWithKeys(fn (PartnerStatus $s) => [$s->value => $s->label()])->all())
                ->default(PartnerStatus::Active->value)
                ->helperText('Só os parceiros activos aparecem aos clientes.')
                ->required(),
            TextInput::make('commission')->label('Comissão (%)')
                ->helperText('Deixe vazio até haver acordo comercial. Por exemplo 10 ou 12,5.')
                ->suffix('%')
                ->rules([
                    fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (blank($value)) {
                            return;
                        }

                        try {
                            $bps = DecimalInput::toScaled((string) $value, 2);
                        } catch (InvalidArgumentException $e) {
                            $fail($e->getMessage());

                            return;
                        }

                        if ($bps > 10_000) {
                            $fail('A comissão não pode passar de 100 %.');
                        }
                    },
                ]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toValues(array $data): array
    {
        return [
            'name' => trim((string) $data['name']),
            'nuit' => filled($data['nuit'] ?? null) ? $data['nuit'] : null,
            'status' => $data['status'],
            'commission_bps' => filled($data['commission'] ?? null) ? DecimalInput::toScaled((string) $data['commission'], 2) : null,
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Parceiro')->searchable()->sortable(),
                TextColumn::make('nuit')->label('NUIT')->placeholder('—'),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => $state instanceof PartnerStatus ? $state->label() : (string) $state)
                    ->color(fn ($state) => $state === PartnerStatus::Active ? 'success' : 'warning'),
                TextColumn::make('commission_bps')->label('Comissão')
                    ->formatStateUsing(fn ($state) => $state === null ? 'por definir' : DecimalInput::fromScaled((int) $state, 2).' %'),
                TextColumn::make('stores_count')->label('Lojas')->counts('stores'),
            ])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('Ainda não há parceiros')
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPartners::route('/'),
            'create' => CreatePartner::route('/create'),
            'edit' => EditPartner::route('/{record}/edit'),
        ];
    }
}
