<?php

namespace App\Http\Requests\Admin\Subscriptions;

use Illuminate\Foundation\Http\FormRequest;

class RenewSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'months' => ['required', 'integer', 'in:1,12'],
            'idempotency_key' => ['required', 'uuid'],
            'payment_method' => ['required', 'in:cash,bank_transfer'],
            'payment_confirmed' => ['required', 'accepted'],
        ];
    }
}
