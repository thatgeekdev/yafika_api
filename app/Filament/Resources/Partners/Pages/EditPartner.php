<?php

namespace App\Filament\Resources\Partners\Pages;

use App\Filament\Resources\Partners\PartnerResource;
use App\Models\Partner;
use App\Services\Admin\AuditLogger;
use App\Support\DecimalInput;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditPartner extends EditRecord
{
    protected static string $resource = PartnerResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Partner $partner */
        $partner = $this->getRecord();

        return [
            'name' => $partner->name,
            'nuit' => $partner->nuit,
            'status' => $partner->status->value,
            'commission' => $partner->commission_bps === null ? null : DecimalInput::fromScaled($partner->commission_bps, 2),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data): Model {
            $keys = ['name', 'nuit', 'status', 'commission_bps'];
            $before = $record->only($keys);
            $values = PartnerResource::toValues($data);

            $record->update($values);

            app(AuditLogger::class)->record('partner.updated', $record, $before, $record->only($keys), auth()->user());

            return $record;
        });
    }
}
