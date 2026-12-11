<?php

namespace App\Http\Requests\Admin\Cards;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'profile_id' => [
                'nullable',
                'integer',
                Rule::exists('profiles', 'id')->where('user_id', $this->input('user_id')),
            ],
            'uid' => ['required', 'string', 'max:190', 'unique:cards,uid'],
            'label' => ['nullable', 'string', 'max:190'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ];
    }
}
