<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Services\Admin\AuditLogger;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /** A alteração de nome ou email fica na auditoria. */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $before = $record->only(['name', 'email']);

        $record->update($data);

        app(AuditLogger::class)->record('user.updated', $record, $before, $record->only(['name', 'email']), auth()->user());

        return $record;
    }
}
