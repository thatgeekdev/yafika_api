<?php

namespace App\Http\Requests\Me;

use App\Rules\MozambiqueCoordinates;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Criar ou actualizar uma morada. No PATCH todos os campos são opcionais.
 */
class AddressRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('PATCH') || $this->isMethod('PUT') ? 'sometimes' : 'required';

        return [
            'label' => [$required, 'string', 'min:1', 'max:50'],
            'neighborhood' => [$required, 'string', 'min:2', 'max:100'],
            'reference_point' => [$required, 'string', 'min:3', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:300'],
            'latitude' => [$required, 'numeric', 'between:-90,90'],
            'longitude' => [$required, 'numeric', 'between:-180,180', $this->insideMozambique()],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reference_point.required' => 'Indique um ponto de referência para o entregador encontrar a morada.',
            'reference_point.min' => 'O ponto de referência é muito curto.',
            'neighborhood.required' => 'Indique o bairro.',
            'label.required' => 'Dê um nome à morada (por exemplo, Casa).',
        ];
    }

    private function insideMozambique(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $latitude = $this->input('latitude');

            if (! is_numeric($latitude) || ! is_numeric($value)) {
                return; // as outras regras já falham
            }

            if (! MozambiqueCoordinates::contains((float) $latitude, (float) $value)) {
                $fail('O ponto no mapa tem de estar em Moçambique.');
            }
        };
    }
}
