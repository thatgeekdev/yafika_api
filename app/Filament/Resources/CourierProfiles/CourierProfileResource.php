<?php

namespace App\Filament\Resources\CourierProfiles;

use App\Enums\PermissionName;
use App\Filament\Resources\CourierProfiles\Pages\ListCourierProfiles;
use App\Filament\Resources\CourierProfiles\Pages\ViewCourierProfile;
use App\Filament\Resources\ReadOnlyResource;
use App\Filament\Support\Painel;
use App\Models\CourierProfile;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CourierProfileResource extends ReadOnlyResource
{
    protected static ?string $model = CourierProfile::class;

    protected static ?string $permission = PermissionName::CouriersApprove->value;

    protected static ?string $modelLabel = 'candidatura de entregador';

    protected static ?string $pluralModelLabel = 'entregadores';

    protected static ?string $navigationLabel = 'Entregadores';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|\UnitEnum|null $navigationGroup = 'Pessoas';

    public static function getNavigationBadge(): ?string
    {
        $pending = CourierProfile::query()->where('status', 'pending')->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Candidatura')->columns(2)->schema([
                TextEntry::make('user.name')->label('Nome'),
                TextEntry::make('user.phone')->label('Telefone'),
                TextEntry::make('vehicle_type')->label('Veículo')
                    ->formatStateUsing(fn ($state) => Painel::label($state, Painel::VEHICLE)),
                TextEntry::make('plate')->label('Matrícula')->placeholder('—'),
                TextEntry::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => Painel::label($state, Painel::COURIER))
                    ->color(fn ($state) => Painel::color($state)),
                TextEntry::make('created_at')->label('Enviada em')->dateTime('d/m/Y H:i'),
                TextEntry::make('rejection_reason')->label('Motivo da rejeição')->placeholder('—'),
                TextEntry::make('reviewed_at')->label('Decidida em')->dateTime('d/m/Y H:i')->placeholder('—'),
            ]),
            Section::make('Documentos')->schema([
                TextEntry::make('document_path')->label('Documento de identificação')
                    ->state('Enviado e guardado em disco privado'),
                TextEntry::make('face_path')->label('Fotografia do rosto')
                    ->state('Enviada e guardada em disco privado'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')->label('Nome')->searchable(),
                TextColumn::make('user.phone')->label('Telefone')->searchable(),
                TextColumn::make('vehicle_type')->label('Veículo')
                    ->formatStateUsing(fn ($state) => Painel::label($state, Painel::VEHICLE)),
                TextColumn::make('plate')->label('Matrícula'),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => Painel::label($state, Painel::COURIER))
                    ->color(fn ($state) => Painel::color($state)),
                TextColumn::make('created_at')->label('Enviada em')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([SelectFilter::make('status')->label('Estado')->options(Painel::COURIER)->default('pending')])
            ->recordActions([ViewAction::make()])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCourierProfiles::route('/'),
            'view' => ViewCourierProfile::route('/{record}'),
        ];
    }
}
