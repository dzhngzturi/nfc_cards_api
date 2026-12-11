<?php

namespace App\Http\Requests\Admin\Users;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Support\AdminPermissions;

class StoreStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:72'],
            'permissions' => ['present', 'array', 'list'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(AdminPermissions::ALL)],
            'role' => ['prohibited'],
            'is_active' => ['prohibited'],
        ];
    }
}
