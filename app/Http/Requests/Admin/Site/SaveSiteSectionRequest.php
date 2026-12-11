<?php

namespace App\Http\Requests\Admin\Site;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSiteSectionRequest extends FormRequest
{
    private const TYPES = [
        'hero',
        'nfc_demo',
        'benefits',
        'solutions',
        'products',
        'steps',
        'clients',
        'faq',
        'contact',
        'text_image',
        'cards',
        'gallery',
        'video',
        'cta',
    ];

    private const PAGES = [
        'home',
        'qr-digitalcard',
        'qr-menu',
        'google-reviews',
    ];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $section = $this->route('siteSection');

        $create = $section === null;

        $page = $this->query('page_key', 'home');

        return [
            'key' => [
                $create ? 'required' : 'sometimes',
                'string',
                'max:100',
                'regex:/^[a-z][a-z0-9_-]*$/',
                Rule::unique('site_sections', 'key')
                    ->where('page_key', $page)
                    ->ignore($section?->id),
            ],

            'title' => [
                $create ? 'required' : 'sometimes',
                'string',
                'max:255',
            ],

            'type' => [
                'sometimes',
                Rule::in(config('site.section_types')),
            ],

            'content' => [
                $create ? 'required' : 'sometimes',
                'array',
            ],

            'settings' => [
                'sometimes',
                'array',
            ],

            'position' => [
                'sometimes',
                'integer',
                'min:0',
            ],

            'is_active' => [
                'sometimes',
                'boolean',
            ],

            'page_key' => [
                'sometimes',
                'string',
                Rule::in(config('site.pages')),
                Rule::in([$this->query('page_key', 'home')]),
            ],
        ];
    }
}
