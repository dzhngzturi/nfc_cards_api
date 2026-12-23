<?php

namespace App\Http\Requests\Profile;

use App\Services\Profile\ProfileMediaType;
use Illuminate\Foundation\Http\FormRequest;

abstract class ProfileImageRequest extends FormRequest
{
    abstract protected function type(): ProfileMediaType;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            $this->type()->value => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
            'position' => 'nullable|numeric|min:0|max:100',
        ];
    }
}
