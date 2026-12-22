<?php

namespace App\Http\Requests\Admin\Catalog;

use App\Support\OrderMoneyLimits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductVariantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $product = $this->route('product');
        return [
            'slug' => [
                'required',
                'string',
                'max:255',
                Rule::unique('product_variants', 'slug')
                    ->where('product_id', $product->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'price_cents' => [
                'required',
                'integer',
                'min:0',
                'max:' . OrderMoneyLimits::MAX_CENTS,
            ],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'is_custom_design' => ['sometimes', 'boolean'],
            'images' => ['nullable', 'array'],
            'meta' => ['nullable', 'array'],
        ];
    }
}
