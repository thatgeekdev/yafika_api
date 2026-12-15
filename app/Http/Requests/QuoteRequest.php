<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class QuoteRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'store_id' => ['required', 'integer', 'min:1'],
            'address_id' => ['required', 'integer', 'min:1'],
            'items' => ['required', 'array', 'min:1', 'max:'.config('delivery.max_quote_lines')],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.config('delivery.max_quantity_per_line')],
            'items.*.option_ids' => ['sometimes', 'array', 'max:50'],
            'items.*.option_ids.*' => ['integer', 'min:1', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Acrescente pelo menos um produto.',
            'items.min' => 'Acrescente pelo menos um produto.',
            'items.*.quantity.min' => 'A quantidade tem de ser pelo menos 1.',
        ];
    }
}
