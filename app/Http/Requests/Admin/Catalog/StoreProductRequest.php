<?php

namespace App\Http\Requests\Admin\Catalog;

use App\Support\OrderMoneyLimits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category_id' => [
                'nullable',
                'integer',
                'exists:categories,id',
            ],
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                'unique:products,slug',
            ],
            'description' => ['nullable', 'string'],
            'price_cents' => [
                'required',
                'integer',
                'min:0',
                'max:' . OrderMoneyLimits::MAX_CENTS,
            ],
            'type' => ['required', 'string', 'max:100'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function productData(): array
    {
        $data = $this->validated();
        $data['slug'] = $data['slug'] ?? Str::slug($data['name']);

        if ($data['slug'] === '') {
            throw new HttpResponseException(response()->json([
                'message' => 'Invalid product slug.',
            ], 422));
        }

        $this->merge(['slug' => $data['slug']]);
        $this->validate(['slug' => ['required', 'unique:products,slug']]);

        return $data;
    }
}
