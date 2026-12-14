<?php

namespace App\Http\Requests\Courier;

use App\Enums\DeliveryFailureReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FailDeliveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::in(DeliveryFailureReason::values())],
            'note' => [Rule::requiredIf(fn (): bool => $this->input('reason') === DeliveryFailureReason::Other->value), 'nullable', 'string', 'min:3', 'max:500'],
        ];
    }
}
