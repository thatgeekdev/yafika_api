<?php

namespace App\Filament\Parceiro\Pages;

use App\Filament\Support\DbImageUpload;
use App\Models\MediaFile;
use App\Models\Store;
use App\Services\Admin\AuditLogger;
use App\Support\PhoneNumber;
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
            Section::make('Logótipo')->schema([
                DbImageUpload::make('logo_path', 'Logótipo da loja', 512)
                    ->helperText('Aparece aos clientes na lista de lojas. Foto quadrada, em JPEG, PNG ou WebP, até 5 MB.'),
            ]),
            Section::make('Loja')->columns(2)->schema([
                TextInput::make('name')->label('Nome')->disabled()->dehydrated(false),
                TextInput::make('phone')->label('Telefone')->tel()->maxLength(20)
                    ->rules([
                        fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                            if (filled($value) && PhoneNumber::normalize((string) $value) === null) {
                                $fail('Indique um número de Moçambique válido.');
                            }
                        },
                    ]),
                TextInput::make('mpesa_number')->label('Número M-Pesa para receber')->tel()->maxLength(20)
                    ->helperText('Os clientes pagam os produtos a este número.')
                    ->rules([
                        fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                            if (filled($value) && PhoneNumber::normalize((string) $value) === null) {
                                $fail('Indique um número de Moçambique válido.');
                            }
                        },
                    ]),
                TextInput::make('mpesa_holder')->label('Nome na conta M-Pesa')->maxLength(120)
                    ->helperText('O cliente vê este nome ao pagar.'),
                TextInput::make('address_line')->label('Morada')->required()->maxLength(255)->columnSpanFull(),
                Textarea::make('description')->label('Descrição')->maxLength(500)->columnSpanFull(),
            ]),
        ]);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $keys = ['is_paused', 'phone', 'mpesa_number', 'mpesa_holder', 'address_line', 'description', 'logo_path'];
        $before = $record->only($keys);
        $oldLogo = $record instanceof Store ? $record->logo_path : null;

        $data['phone'] = filled($data['phone'] ?? null) ? PhoneNumber::normalize((string) $data['phone']) : null;
        $data['mpesa_number'] = filled($data['mpesa_number'] ?? null) ? PhoneNumber::normalize((string) $data['mpesa_number']) : null;
        $data['mpesa_holder'] = filled($data['mpesa_holder'] ?? null) ? trim((string) $data['mpesa_holder']) : null;

        $record->update(array_intersect_key($data, array_flip($keys)));

        if ($oldLogo !== null && $oldLogo !== $record->logo_path) {
            MediaFile::forget($oldLogo);
        }

        app(AuditLogger::class)->record('store.updated', $record, $before, $record->only($keys), auth()->user());

        return $record;
    }
}
