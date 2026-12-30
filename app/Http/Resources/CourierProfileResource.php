<?php

namespace App\Http\Resources;

use App\Models\CourierProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A candidatura vista pelo próprio entregador. Os documentos nunca são
 * devolvidos: só se indica que foram enviados.
 *
 * @mixin CourierProfile
 */
class CourierProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'vehicle_type' => $this->vehicle_type->value,
            'plate' => $this->plate,
            'documents_sent' => true,
            'rejection_reason' => $this->rejection_reason,
            'submitted_at' => $this->created_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
        ];
    }
}
