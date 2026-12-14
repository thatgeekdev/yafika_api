<?php

namespace App\Http\Requests\Courier;

use App\Enums\VehicleType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CourierOnboardingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $plate = $this->input('plate');

        if (is_string($plate)) {
            $this->merge(['plate' => strtoupper(trim(preg_replace('/\s+/', ' ', $plate) ?? $plate))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $needsPlate = VehicleType::tryFrom((string) $this->input('vehicle_type'))?->needsPlate() ?? false;

        return [
            'vehicle_type' => ['required', Rule::in(VehicleType::values())],
            'plate' => $needsPlate
                ? ['required', 'string', 'regex:/^[A-Z0-9][A-Z0-9 -]{3,14}[A-Z0-9]$/']
                : ['nullable', 'prohibited'],
            'document_photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'face_photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'plate.required' => 'Indique a matrícula do veículo.',
            'plate.regex' => 'A matrícula não parece válida.',
            'plate.prohibited' => 'A bicicleta não tem matrícula.',
            'document_photo.required' => 'Envie a fotografia do documento de identificação.',
            'face_photo.required' => 'Envie uma fotografia do seu rosto.',
            'document_photo.max' => 'A fotografia do documento não pode ter mais de 5 MB.',
            'face_photo.max' => 'A fotografia do rosto não pode ter mais de 5 MB.',
            'document_photo.image' => 'O documento tem de ser uma fotografia (JPG ou PNG).',
            'face_photo.image' => 'O rosto tem de ser uma fotografia (JPG ou PNG).',
        ];
    }
}
