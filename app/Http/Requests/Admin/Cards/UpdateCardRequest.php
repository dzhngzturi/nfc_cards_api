<?php

namespace App\Http\Requests\Admin\Cards;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // The physical NFC/QR card already contains this UID: never change it.
            'uid' => ['prohibited'],
            'label' => ['nullable', 'string', 'max:190'],
            'user_id' => ['sometimes', 'integer', 'exists:users,id'],
            'profile_id' => ['nullable', 'integer', 'exists:profiles,id'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ];
    }
}
