<?php

namespace App\Http\Requests\Admin\Users;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Support\AdminPermissions;

class UpdateStaffPermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('user')->role === 'admin';
    }

    public function rules(): array
    {
        return ['permissions' => ['present', 'array', 'list'], 'permissions.*' => ['required', 'string', 'distinct', Rule::in(AdminPermissions::ALL)]];
    }
}
