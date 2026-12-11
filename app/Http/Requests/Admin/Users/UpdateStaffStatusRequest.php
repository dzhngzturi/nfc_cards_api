<?php

namespace App\Http\Requests\Admin\Users;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStaffStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('user')->role === 'admin';
    }

    public function rules(): array
    {
        return ['is_active' => ['required', 'boolean']];
    }
}
