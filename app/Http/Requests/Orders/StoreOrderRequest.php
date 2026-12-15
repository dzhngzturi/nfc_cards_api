<?php

namespace App\Http\Requests\Orders;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $key = $this->header('Idempotency-Key');

        if ($key !== null) {
            $this->merge([
                'idempotency_key' => is_string($key)
                    ? strtolower(trim($key))
                    : $key,
            ]);
        } else {
            $this->merge([
                'idempotency_key' => null,
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => [
                'nullable',
                'string',
                'uuid',
            ],

            'customer_name' => [
                'required',
                'string',
                'max:255',
            ],

            'customer_email' => [
                'required',
                'email',
                'max:255',
            ],

            'customer_phone' => [
                'required',
                'string',
                'max:255',
            ],

            'shipping_address' => [
                'required',
                'string',
                'max:500',
            ],

            'currency' => [
                'nullable',
                'in:EUR',
            ],

            'payment_method' => [
                'required',
                'string',
                'in:cash_on_delivery,bank_transfer',
            ],

            'items' => [
                'required',
                'array',
                'min:1',
                'max:50',
            ],

            'items.*.product_id' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'items.*.product_variant_id' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'items.*.quantity' => [
                'required',
                'integer',
                'min:1',
                'max:100',
            ],

            'items.*.customization' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ];
    }
}
