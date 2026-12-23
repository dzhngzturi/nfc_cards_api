<?php

namespace App\Http\Requests\Profile;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'full_name' => 'sometimes|required|string|max:255',
            'job_title' => 'nullable|string|max:255',
            'company' => 'nullable|string|max:255',
            'bio' => 'nullable|string',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'website' => 'nullable|url:http,https|max:255',
            'social_links' => 'nullable|array',
            'social_links.*' => 'nullable|string|max:500',
            'avatar_position' => 'nullable|numeric|min:0|max:100',
            'cover_position' => 'nullable|numeric|min:0|max:100',
            'mode' => 'sometimes|required|in:standard,exchange,connect,jumplink',
            'jumplink_url' => 'nullable|url:http,https|max:255',
            'is_public' => 'sometimes|required|boolean',
        ];
    }
}
