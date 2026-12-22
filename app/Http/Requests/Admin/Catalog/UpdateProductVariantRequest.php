<?php

namespace App\Http\Requests\Admin\Catalog;

use App\Support\OrderMoneyLimits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductVariantRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless($this->route('variant')->product_id === $this->route('product')->id, 404);

        return true;
    }

    public function rules(): array
    {
        $product = $this->route('product');
        $variant = $this->route('variant');
        return [
            'slug' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('product_variants', 'slug')
                    ->where('product_id', $product->id)
                    ->ignore($variant->id),
            ],
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
            ],
            'price_cents' => [
                'sometimes',
                'integer',
                'min:0',
                'max:' . OrderMoneyLimits::MAX_CENTS,
            ],
            'sort_order' => [
                'sometimes',
                'integer',
                'min:0',
            ],
            'is_active' => [
                'sometimes',
                'boolean',
            ],
            'is_custom_design' => [
                'sometimes',
                'boolean',
            ],
            'images' => ['sometimes', 'nullable', 'array'],
            'meta' => ['sometimes', 'nullable', 'array'],
        ];
    }
}
