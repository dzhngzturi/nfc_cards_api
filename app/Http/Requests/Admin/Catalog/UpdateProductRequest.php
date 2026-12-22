<?php

namespace App\Http\Requests\Admin\Catalog;

use App\Support\OrderMoneyLimits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $product = $this->route('product');
        return [
            'category_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:categories,id',
            ],
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
            ],
            'slug' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('products', 'slug')
                    ->ignore($product->id),
            ],
            'description' => [
                'sometimes',
                'nullable',
                'string',
            ],
            'price_cents' => [
                'sometimes',
                'integer',
                'min:0',
                'max:' . OrderMoneyLimits::MAX_CENTS,
            ],
            'type' => [
                'sometimes',
                'required',
                'string',
                'max:100',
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
        ];
    }
}
