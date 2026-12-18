<?php

namespace App\Filament\Parceiro\Pages;

use App\Services\Admin\AuditLogger;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/**
 * Dados da loja que o próprio parceiro pode mudar, e o botão de pausar pedidos.
 * O nome, a comissão e a publicação ficam com a equipa da Yafika.
 */
class EditStoreProfile extends EditTenantProfile
{
    public static function getLabel(): string
    {
        return 'Dados da loja';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Pedidos')->schema([
                Toggle::make('is_paused')
                    ->label('Pausar pedidos')
                    ->helperText('Enquanto estiver ligado, os clientes não conseguem fazer pedidos nesta loja. Os pedidos já feitos continuam.'),
            ]),
            Section::make('Loja')->columns(2)->schema([
                TextInput::make('name')->label('Nome')->disabled()->dehydrated(false),
                TextInput::make('phone')->label('Telefone')->tel()->maxLength(20),
                TextInput::make('address_line')->label('Morada')->required()->maxLength(255)->columnSpanFull(),
                Textarea::make('description')->label('Descrição')->maxLength(500)->columnSpanFull(),
            ]),
        ]);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $keys = ['is_paused', 'phone', 'address_line', 'description'];
        $before = $record->only($keys);

        $record->update(array_intersect_key($data, array_flip($keys)));

        app(AuditLogger::class)->record('store.updated', $record, $before, $record->only($keys), auth()->user());

        return $record;
    }
}
