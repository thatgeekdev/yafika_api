<?php

namespace App\Http\Resources;

use App\Models\OptionGroup;
use App\Models\Product;
use App\Support\MediaUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Produto no menu. O preço é indicativo: o preço oficial é recalculado pelo
 * servidor ao criar o pedido.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'price_minor' => $this->price_minor,
            'currency' => $this->currency,
            'image_url' => MediaUrl::public($this->image_path),
            'is_available' => $this->is_available,
            'option_groups' => $this->optionGroups->map(fn (OptionGroup $group) => [
                'id' => $group->id,
                'name' => $group->name,
                'min_select' => $group->min_select,
                'max_select' => $group->max_select,
                'required' => $group->isRequired(),
                'options' => $group->options->map(fn ($option) => [
                    'id' => $option->id,
                    'name' => $option->name,
                    'price_delta_minor' => $option->price_delta_minor,
                    'is_available' => $option->is_available,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }
}
